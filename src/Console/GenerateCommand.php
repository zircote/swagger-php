<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Console;

use OpenApi\Builder;
use OpenApi\Builder\Result;
use OpenApi\Contracts\ComponentNamerInterface;
use OpenApi\Contracts\PluginInterface;
use OpenApi\Generator;
use OpenApi\Utils\Pipeline;
use OpenApi\Utils\SourceFinder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'openapi',
    description: 'Generate OpenAPI documentation',
)]
class GenerateCommand extends Command
{
    public function __construct(
        protected ConsoleLogger $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('paths', InputArgument::IS_ARRAY, 'Source path(s) to scan, optional with a plugin that adds sources')
            ->addOption('config', 'c', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Generator/Augmenter config; keys differ per mode, see -D (e.g. -c operationId.hash=false)')
            ->addOption('defaults', 'D', InputOption::VALUE_NONE, 'Show default config')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Path to store the generated documentation (e.g. -o openapi.yaml)')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Force yaml or json', GenerateFormat::AUTO->value)
            ->addOption('exclude', 'e', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Exclude path(s) (e.g. -e vendor -e library/Zend)')
            ->addOption('pattern', 'n', InputOption::VALUE_REQUIRED, 'Pattern of files to scan (e.g. -n "/\.(phps|php)$/")', '*.php')
            ->addOption('bootstrap', 'b', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Bootstrap php file(s) for defining constants, etc. (e.g. -b config/constants.php)')
            ->addOption('add-processor', 'a', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Register an additional processor (deprecated, removed in 8.0)')
            ->addOption('remove-processor', 'r', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Remove an existing processor (deprecated, removed in 8.0)')
            ->addOption('version', null, InputOption::VALUE_REQUIRED, 'The OpenAPI version')
            ->addOption('document', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Add a hand-written OpenAPI 3.1 document, JSON or YAML (e.g. --document openapi-base.yaml)')
            ->addOption('plugin', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Add this plugin class, built without settings (e.g. --plugin "Vendor\\Package\\Plugin")')
            ->addOption('discover-plugins', null, InputOption::VALUE_NONE, 'Add the plugins declared in composer.json by the packages of the installation openapi runs from, after the --plugin ones')
            ->addOption('component-namer', null, InputOption::VALUE_REQUIRED, "Name components with this class, a built-in namer's class name or a FQCN (e.g. --component-namer QualifiedName)")
            ->addOption('mode', 'm', InputOption::VALUE_REQUIRED, 'Set mode classic, hybrid or spec (deprecated, removed in 8.0 - leave it out for hybrid)', Builder\Mode::HYBRID->value)
            ->addOption('debug', 'd', InputOption::VALUE_NONE, 'Show additional error information');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $generateInput = GenerateInput::fromInput($input);

        $io->setVerbosity($generateInput->debug ? OutputInterface::VERBOSITY_DEBUG : $io->getVerbosity());

        foreach ($generateInput->getBootstrapFilenames() as $filename) {
            if ($io->isVerbose()) {
                $io->info('Bootstrapping: ' . $filename);
            }

            require_once $filename;
        }

        if ($generateInput->defaults) {
            $io->title('Default config');
            $io->writeln(json_encode($this->getDefaultConfig($generateInput), JSON_PRETTY_PRINT) ?: '{}');

            return Command::SUCCESS;
        }

        if ($generateInput->paths === [] && $generateInput->plugins === [] && !$generateInput->discoverPlugins) {
            throw new RuntimeException('Not enough arguments (missing: "paths"). Give a path to scan, or a plugin that adds sources with --plugin or --discover-plugins.');
        }

        $result = $this->generate($generateInput);

        if (!$generateInput->output) {
            if ($generateInput->format->isJson()) {
                echo $result->toJson();
            } else {
                echo $result->toYaml();
            }
            echo "\n";
        } else {
            $result->saveAs((string) $this->outputPath($generateInput), $generateInput->format->value);
        }

        return $this->logger->hasErrored() ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * The config keys `--config` accepts; these differ per mode.
     *
     * Mirrors the routing in {@see self::splitConfig()}: classic configures the Generator,
     * spec the augmenter pipeline, and hybrid both — the Generator only for its own
     * `generator.*` keys, since hybrid runs no classic processors.
     *
     * @return array<string,mixed>
     */
    protected function getDefaultConfig(GenerateInput $input): array
    {
        return match ($input->mode) {
            Builder\Mode::CLASSIC => (new Generator())->getDefaultConfig(),
            Builder\Mode::SPEC => (new Builder())->getAugmenters()->getConfig(),
            Builder\Mode::HYBRID => ['generator' => (new Generator())->getDefaultConfig()['generator']]
                + (new Builder())->getAugmenters()->getConfig(),
        };
    }

    /**
     * Split `-c` into the Generator's share and the augmenters'.
     *
     * Hybrid empties the Generator's processor pipeline, so processor keys would reach
     * nothing there; everything but `generator.*` goes to the augmenters, which do run.
     *
     * @return array{0: array<int|string, mixed>, 1: list<string>} generator, augmenters
     */
    protected function splitConfig(GenerateInput $input): array
    {
        if ($input->mode !== Builder\Mode::HYBRID) {
            return $input->mode === Builder\Mode::SPEC ? [[], $input->config] : [$input->config, []];
        }

        $generator = [];
        $augmenters = [];
        foreach ($input->config as $option) {
            // each -c is a `key=value` string
            if (str_starts_with($option, 'generator.')) {
                $generator[] = $option;
            } else {
                $augmenters[] = $option;
            }
        }

        return [$generator, $augmenters];
    }

    protected function generate(GenerateInput $input): Result
    {
        $builder = (new Builder($this->logger))->setMode($input->mode);

        // a plugin may add the sources instead
        if ($input->paths !== []) {
            $builder->addSource(new SourceFinder($input->paths, $input->exclude, $input->pattern));
        }

        // documents first, so every plugin's specification hook sees them
        foreach ($input->documents as $document) {
            $builder->withDocument($this->checkDocument($document, $this->outputPath($input)));
        }

        $builder->withPlugins(array_map($this->checkPlugin(...), $input->plugins));

        if ($input->discoverPlugins) {
            $this->checkDiscoveryInstallation();
            $builder->withDiscoveredPlugins();
        }

        if ($input->version !== null) {
            $builder->setVersion($input->version);
        }

        if ($input->componentNamer !== null) {
            $builder->setComponentNamer($this->createComponentNamer($input->componentNamer));
        }

        [$generatorConfig, $augmenterConfig] = $this->splitConfig($input);

        if ($generatorConfig !== [] || $input->addProcessor || $input->removeProcessor) {
            $builder->withGenerator(function (Generator $generator) use ($input, $generatorConfig): void {
                // -c takes `key=value` strings; Generator::setConfig() normalises them
                /** @var array<string, mixed> $config */
                $config = $generatorConfig;
                $generator->setConfig($config);

                foreach ($input->addProcessor as $processor) {
                    $class = '\OpenApi\Processors\\' . ucfirst((string) $processor);
                    if (class_exists($class)) {
                        $processor = new $class();
                    } elseif (class_exists($processor)) {
                        $processor = new $processor();
                    }
                    // neither branch above matching leaves $processor as the raw -a string,
                    // which the pipeline cannot invoke; not validated here, as it never was
                    /** @var callable&object $pipe */
                    $pipe = $processor;
                    $generator->getProcessorPipeline()->add($pipe);
                }

                foreach ($input->removeProcessor as $processor) {
                    $class = class_exists($processor)
                        ? $processor
                        : '\OpenApi\Processors\\' . ucfirst((string) $processor);
                    /** @var class-string $remove */
                    $remove = $class;
                    $generator->getProcessorPipeline()->remove($remove);
                }
            });
        }

        if ($augmenterConfig !== []) {
            $builder->withAugmenters(function (Pipeline $augmenters) use ($augmenterConfig): void {
                $augmenters->configure($augmenterConfig);
            });
        }

        return $builder->build();
    }

    /**
     * Warns when the working directory has a Composer installation of its own that discovery does not read,
     * as with a global install of openapi run in a project.
     */
    protected function checkDiscoveryInstallation(): void
    {
        $project = realpath('vendor');
        $installation = (new Builder\PluginDiscovery($this->logger))->defaultVendorDir();
        if ($project === false || !is_file($project . '/composer/installed.json') || $installation === null || realpath($installation) === $project) {
            return;
        }

        $this->logger->warning(sprintf('Plugins are discovered in "%s", where openapi is installed, not in "%s"; run the project\'s vendor/bin/openapi to discover its plugins', $installation, $project));
    }

    /**
     * Refuses a mistyped `--plugin` up front; the builder would only skip it, and build without it.
     */
    protected function checkPlugin(string $class): string
    {
        if (!class_exists($class) || !is_a($class, PluginInterface::class, true)) {
            throw new InvalidOptionException(sprintf(
                'The value "%s" is not valid for the "plugin" option. Expected a class implementing %s.',
                $class,
                PluginInterface::class,
            ));
        }

        return $class;
    }

    /**
     * The file `-o` writes to, or null for stdout.
     */
    protected function outputPath(GenerateInput $input): ?string
    {
        if (!$input->output) {
            return null;
        }

        return is_dir($input->output) ? $input->output . '/openapi.yaml' : $input->output;
    }

    /**
     * Refuses a missing `--document` up front; the builder would only find out halfway through the build.
     *
     * Also refuses the file the output goes to, which the build would overwrite.
     */
    protected function checkDocument(string $filename, ?string $output): string
    {
        if (!is_file($filename) || !is_readable($filename)) {
            throw new InvalidOptionException(sprintf(
                'The value "%s" is not valid for the "document" option. Expected a readable JSON or YAML file.',
                $filename,
            ));
        }

        if ($output !== null && realpath($filename) === realpath($output)) {
            throw new InvalidOptionException(sprintf(
                'The value "%s" is not valid for the "document" option. It is also the output file.',
                $filename,
            ));
        }

        return $filename;
    }

    /**
     * A built-in namer by its short name, or any class by its FQCN; built without arguments.
     */
    protected function createComponentNamer(string $name): ComponentNamerInterface
    {
        $class = class_exists($name) ? $name : 'OpenApi\\ComponentNamer\\' . $name;

        if (!is_a($class, ComponentNamerInterface::class, true)) {
            throw new InvalidOptionException(sprintf(
                'The value "%s" is not valid for the "component-namer" option. Expected a class implementing %s.',
                $name,
                ComponentNamerInterface::class,
            ));
        }

        return new $class();
    }
}
