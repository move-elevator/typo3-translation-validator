<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MoveElevator\Typo3TranslationValidator\Command;

use MoveElevator\ComposerTranslationValidator\Config\TranslationValidatorConfig;
use MoveElevator\ComposerTranslationValidator\Result\{FormatType, Output};
use MoveElevator\ComposerTranslationValidator\Service\ValidationOrchestrationService;
use MoveElevator\ComposerTranslationValidator\Validator\ValidatorInterface;
use MoveElevator\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use MoveElevator\Typo3TranslationValidator\Service\{ConfigBridge, ExtensionTargetSelector};
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\{ConsoleOutputInterface, OutputInterface};
use Symfony\Component\Console\Style\SymfonyStyle;

use function implode;
use function in_array;
use function sprintf;

/**
 * ValidateCommand.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[AsCommand(name: 'translations:validate', description: 'Validate translation files of one or more TYPO3 extensions.')]
final class ValidateCommand extends Command
{
    private const FAIL_ON_LEVELS = ['error', 'warning'];

    public function __construct(
        private readonly ExtensionTargetSelector $targetSelector,
        private readonly ConfigBridge $configBridge,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'extensions',
                InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
                'One or more extension keys to validate (omit when using --vendor).',
            )
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Discover all extensions under the given vendor(s) (comma-separated).')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Treat warnings as errors.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: cli, json or github.', 'cli')
            ->addOption('fail-on', null, InputOption::VALUE_REQUIRED, 'Fail level: error or warning.', 'error')
            ->addOption('only', 'o', InputOption::VALUE_REQUIRED, 'Run only listed validators (FQCN, comma-separated).')
            ->addOption('skip', 's', InputOption::VALUE_REQUIRED, 'Skip listed validators (FQCN, comma-separated).')
            ->addOption('exclude', 'e', InputOption::VALUE_REQUIRED, 'Exclude files matching glob patterns (comma-separated, e.g. "**/backup/**,**/*.bak").')
            ->addOption('recursive', 'r', InputOption::VALUE_NONE, 'Search recursively in language directories.')
            ->addUsage('my_extension')
            ->addUsage('ext_a ext_b ext_c')
            ->addUsage('--vendor=acme,move-elevator')
            ->addUsage('my_extension --strict --format=github')
            ->addUsage('my_extension --fail-on=warning');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $format = FormatType::tryFrom((string) $input->getOption('format'));
        if (null === $format) {
            $io->error('Invalid output format. Use "cli", "json" or "github".');

            return Command::FAILURE;
        }

        $failOn = (string) $input->getOption('fail-on');
        if (!in_array($failOn, self::FAIL_ON_LEVELS, true)) {
            $io->getErrorStyle()->error(sprintf('Invalid --fail-on value "%s". Allowed: %s.', $failOn, implode(', ', self::FAIL_ON_LEVELS)));

            return Command::FAILURE;
        }

        // Human-readable decorations would corrupt the machine-readable
        // formats, so they are emitted for `cli` only.
        if (FormatType::CLI === $format) {
            $io->title('Translation Validator — Validation');
        }
        // Library warnings would corrupt json and github output on stdout.
        $logOutput = FormatType::CLI !== $format && $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $logger = new ConsoleLogger($logOutput);

        $extensions = $this->targetSelector->select($input, $io);
        if (null === $extensions) {
            return Command::FAILURE;
        }
        if ([] === $extensions) {
            return Command::SUCCESS;
        }

        $strict = (bool) $input->getOption('strict') || 'warning' === $failOn;
        $recursive = (bool) $input->getOption('recursive');
        $orchestrator = new ValidationOrchestrationService($logger);

        $aggregateExit = Command::SUCCESS;

        foreach ($extensions as $extensionKey) {
            $exit = $this->validateExtension(
                $extensionKey,
                $input,
                $output,
                $io,
                $logger,
                $orchestrator,
                $format,
                $strict,
                $recursive,
            );

            $aggregateExit = max($aggregateExit, $exit);
        }

        return $aggregateExit;
    }

    private function validateExtension(
        string $extensionKey,
        InputInterface $input,
        OutputInterface $output,
        SymfonyStyle $io,
        ConsoleLogger $logger,
        ValidationOrchestrationService $orchestrator,
        FormatType $format,
        bool $strict,
        bool $recursive,
    ): int {
        if (FormatType::CLI === $format) {
            $io->section(sprintf('Extension: %s', $extensionKey));
        }

        try {
            $config = $this->configBridge->buildConfig($extensionKey, $input);
        } catch (ExtensionNotFoundException $exception) {
            $io->error($exception->getMessage());
            $logger->error($exception->getMessage());

            return Command::FAILURE;
        }

        $paths = $config->getPaths();
        $validators = $this->resolveValidators($orchestrator, $config, $io);
        if (null === $validators) {
            return Command::FAILURE;
        }

        $result = $orchestrator->executeValidation(
            $paths,
            $config->getExclude(),
            $recursive,
            $orchestrator->resolveFileDetectors($config),
            $validators,
            $config,
        );

        if (null === $result) {
            if (FormatType::CLI === $format) {
                $io->warning(sprintf('No translation files found for extension "%s".', $extensionKey));
            }

            return Command::SUCCESS;
        }

        return (new Output(
            $logger,
            $output,
            $input,
            $format,
            $result,
            false,
            $strict,
        ))->summarize();
    }

    /**
     * The library instantiates every `only`/`skip` entry and falls back to the
     * unfiltered config when the filtered list is empty, so a list without any
     * valid entry has to stop here instead of reaching it.
     *
     * @return array<int, class-string<ValidatorInterface>>|null null when a list holds no valid validator
     */
    private function resolveValidators(
        ValidationOrchestrationService $orchestrator,
        TranslationValidatorConfig $config,
        SymfonyStyle $io,
    ): ?array {
        $only = $orchestrator->validateClassInput(ValidatorInterface::class, 'validator', $config->getOnly());
        $skip = $orchestrator->validateClassInput(ValidatorInterface::class, 'validator', $config->getSkip());

        foreach (['only' => [$config->getOnly(), $only], 'skip' => [$config->getSkip(), $skip]] as $setting => [$requested, $valid]) {
            if ([] !== $requested && [] === $valid) {
                $io->getErrorStyle()->error(sprintf('The "%s" setting contains no valid validators.', $setting));

                return null;
            }
        }

        return $orchestrator->resolveValidators($only, $skip, $config);
    }
}
