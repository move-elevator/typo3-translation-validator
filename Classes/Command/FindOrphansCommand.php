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

use MoveElevator\ComposerTranslationValidator\Result\FormatType;
use MoveElevator\Typo3TranslationValidator\Detector\BaselineFilter;
use MoveElevator\Typo3TranslationValidator\Exception\ExtensionNotFoundException;
use MoveElevator\Typo3TranslationValidator\Renderer\{CliReportRenderer, GitHubReportRenderer, JsonReportRenderer, ReportRendererInterface};
use MoveElevator\Typo3TranslationValidator\Result\OrphanReport;
use MoveElevator\Typo3TranslationValidator\Service\{BaselinePathResolver, BaselineStore, ExtensionPathResolver, ExtensionTargetSelector, OrphanReportBuilder};
use MoveElevator\Typo3TranslationValidator\Utility\StringUtility;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Context\Context;

use function count;
use function in_array;
use function is_string;
use function sprintf;

/**
 * FindOrphansCommand.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[AsCommand(name: 'translations:orphans', description: 'Detect orphan (unused) translation keys in TYPO3 extensions.')]
final class FindOrphansCommand extends Command
{
    public function __construct(
        private readonly ExtensionPathResolver $pathResolver,
        private readonly ExtensionTargetSelector $targetSelector,
        private readonly OrphanReportBuilder $reportBuilder,
        private readonly BaselinePathResolver $baselinePathResolver,
        private readonly BaselineStore $baselineStore,
        private readonly BaselineFilter $baselineFilter,
        private readonly Context $context,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'extensions',
                InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
                'One or more extension keys to scan (omit when using --vendor).',
            )
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Discover all extensions under the given vendor(s) (comma-separated).')
            ->addOption('include-missing', null, InputOption::VALUE_NONE, 'Also report references (Fluid/TCA/PHP) that point to undefined translation keys.')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: cli, json or github.', 'cli')
            ->addOption(
                'fail-on',
                null,
                InputOption::VALUE_REQUIRED,
                'Comma-separated finding kinds that should cause a non-zero exit: orphan (keys without any trace), '
                .'orphan-uncertain (keys that only appear as a string literal or dynamic key), missing, any (all three). '
                .'Including "missing" implies --include-missing.',
            )
            ->addOption('baseline', null, InputOption::VALUE_NONE, 'Ignore findings recorded in the baseline file; fail only on findings introduced afterwards.')
            ->addOption('generate-baseline', null, InputOption::VALUE_NONE, 'Write the current findings to the baseline file and exit successfully.')
            ->addOption('baseline-file', null, InputOption::VALUE_REQUIRED, 'Override the baseline file path (default: <ext>/'.BaselinePathResolver::DEFAULT_RELATIVE_PATH.' or orphans.baseline from YAML).')
            ->addUsage('my_extension')
            ->addUsage('ext_a ext_b ext_c')
            ->addUsage('--vendor=acme')
            ->addUsage('my_extension --include-missing')
            ->addUsage('my_extension --fail-on=orphan')
            ->addUsage('my_extension --fail-on=any')
            ->addUsage('my_extension --format=github')
            ->addUsage('my_extension --include-missing --format=json')
            ->addUsage('my_extension --generate-baseline')
            ->addUsage('my_extension --baseline --fail-on=any');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $format = $this->resolveFormat($input, $io);
        if (null === $format) {
            return Command::FAILURE;
        }

        $extensionKeys = $this->targetSelector->select($input, $io);
        if (null === $extensionKeys) {
            return Command::FAILURE;
        }
        if ([] === $extensionKeys) {
            return Command::SUCCESS;
        }

        $extensions = $this->resolvePaths($extensionKeys, $io);
        if (null === $extensions) {
            return Command::FAILURE;
        }

        $failOn = $this->parseFailOn((string) ($input->getOption('fail-on') ?? ''), $io);
        if (null === $failOn) {
            return Command::FAILURE;
        }

        $includeMissing = (bool) $input->getOption('include-missing') || in_array('missing', $failOn, true);
        $baselineFileOverride = $this->stringOption($input, 'baseline-file');

        if (null !== $baselineFileOverride && count($extensions) > 1) {
            // Every extension would read from — and --generate-baseline would
            // overwrite — the same file, leaving only the last one's findings.
            $io->error('--baseline-file addresses a single file and cannot be combined with multiple extensions or --vendor.');

            return Command::FAILURE;
        }

        if ((bool) $input->getOption('generate-baseline')) {
            return $this->generateBaselines($extensions, $includeMissing, $baselineFileOverride, $io);
        }

        $renderer = $this->createRenderer($format, $io, $output, $includeMissing);
        $startNs = hrtime(true);
        $totals = $this->runScans($extensions, $includeMissing, (bool) $input->getOption('baseline'), $baselineFileOverride, $format, $renderer, $io);
        if (null === $totals) {
            return Command::FAILURE;
        }

        $renderer->finish();
        $this->reportTiming($format, $io, count($extensions), $startNs);

        return $this->exitCode($totals, $failOn);
    }

    private function reportTiming(FormatType $format, SymfonyStyle $io, int $extensionCount, int $startNs): void
    {
        if (FormatType::CLI !== $format || !$io->isVerbose()) {
            return;
        }

        $io->writeln(sprintf(
            '<fg=gray>Scanned %d extension(s) in %d ms total.</>',
            $extensionCount,
            (int) round((hrtime(true) - $startNs) / 1_000_000),
        ));
    }

    /**
     * @param array{0: int, 1: int, 2: int} $totals
     * @param list<string>                  $failOn
     */
    private function exitCode(array $totals, array $failOn): int
    {
        [$totalUnused, $totalUncertain, $totalMissing] = $totals;
        $found = ['orphan' => $totalUnused, 'orphan-uncertain' => $totalUncertain, 'missing' => $totalMissing];

        foreach ($failOn as $kind) {
            if (($found[$kind] ?? 0) > 0) {
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string, string> $extensions extension key => absolute path
     *
     * @return array{0: int, 1: int, 2: int}|null [totalUnused, totalUncertain, totalMissing] or null on scan failure
     */
    private function runScans(
        array $extensions,
        bool $includeMissing,
        bool $useBaseline,
        ?string $baselineFileOverride,
        FormatType $format,
        ReportRendererInterface $renderer,
        SymfonyStyle $io,
    ): ?array {
        $totalUnused = 0;
        $totalUncertain = 0;
        $totalMissing = 0;

        foreach ($this->reportBuilder->buildAll($extensions, $includeMissing) as $report) {
            if ($useBaseline) {
                $filtered = $this->applyBaseline($report, $extensions[$report->extensionKey], $baselineFileOverride, $format, $io);
                if (null === $filtered) {
                    return null;
                }
                $report = $filtered;
            }

            $renderer->renderReport($report);
            $totalUnused += $report->unusedOrphanCount();
            $totalUncertain += $report->uncertainOrphanCount();
            $totalMissing += count($report->missingReferences);
        }

        return [$totalUnused, $totalUncertain, $totalMissing];
    }

    private function applyBaseline(
        OrphanReport $report,
        string $extensionPath,
        ?string $baselineFileOverride,
        FormatType $format,
        SymfonyStyle $io,
    ): ?OrphanReport {
        try {
            $baselinePath = $this->baselinePathResolver->resolve($extensionPath, $baselineFileOverride);
            $baseline = $this->baselineStore->load($baselinePath);
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return null;
        }

        if (null === $baseline) {
            $io->error(sprintf('Baseline file "%s" not found. Run with --generate-baseline first.', $baselinePath));

            return null;
        }

        $filterResult = $this->baselineFilter->apply($report, $baseline);

        if (FormatType::CLI === $format && $filterResult->staleCount() > 0) {
            $io->writeln(sprintf(
                '<fg=gray>%d stale baseline entr%s no longer detected — run --generate-baseline to prune.</>',
                $filterResult->staleCount(),
                1 === $filterResult->staleCount() ? 'y' : 'ies',
            ));
        }

        return $filterResult->report;
    }

    /**
     * @param array<string, string> $extensions extension key => absolute path
     */
    private function generateBaselines(array $extensions, bool $includeMissing, ?string $baselineFileOverride, SymfonyStyle $io): int
    {
        foreach ($this->reportBuilder->buildAll($extensions, $includeMissing) as $report) {
            $extensionKey = $report->extensionKey;

            try {
                $baselinePath = $this->baselinePathResolver->resolve($extensions[$extensionKey], $baselineFileOverride);
                $this->baselineStore->write($baselinePath, $report, date('Y-m-d', $this->context->getPropertyFromAspect('date', 'timestamp')));
            } catch (RuntimeException $exception) {
                $io->error($exception->getMessage());

                return Command::FAILURE;
            }

            $io->success(sprintf(
                'Wrote baseline for "%s": %d orphan(s), %d missing reference(s) → %s',
                $extensionKey,
                count($report->orphans),
                count($report->missingReferences),
                $baselinePath,
            ));
        }

        return Command::SUCCESS;
    }

    /**
     * Resolved up front so a mistyped key fails before anything is scanned,
     * rather than after the extensions preceding it in the list.
     *
     * @param list<string> $extensionKeys
     *
     * @return array<string, string>|null extension key => absolute path, or null on failure (already reported)
     */
    private function resolvePaths(array $extensionKeys, SymfonyStyle $io): ?array
    {
        $paths = [];
        foreach ($extensionKeys as $extensionKey) {
            try {
                $paths[$extensionKey] = $this->pathResolver->resolve($extensionKey);
            } catch (ExtensionNotFoundException $exception) {
                $io->error($exception->getMessage());

                return null;
            }
        }

        return $paths;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && '' !== $value ? $value : null;
    }

    private function resolveFormat(InputInterface $input, SymfonyStyle $io): ?FormatType
    {
        $format = FormatType::tryFrom((string) ($input->getOption('format') ?? 'cli'));
        if (null === $format) {
            $io->error('Invalid --format value. Allowed: cli, json, github.');

            return null;
        }

        if (FormatType::CLI === $format) {
            $io->title('Translation Validator — Orphan Detection');
        }

        return $format;
    }

    private function createRenderer(
        FormatType $format,
        SymfonyStyle $io,
        OutputInterface $output,
        bool $includeMissing,
    ): ReportRendererInterface {
        return match ($format) {
            FormatType::JSON => new JsonReportRenderer($output, $includeMissing),
            FormatType::GITHUB => new GitHubReportRenderer($output, $includeMissing),
            FormatType::CLI => new CliReportRenderer($io, $includeMissing),
        };
    }

    /**
     * Parse `--fail-on=orphan,missing` (or `any`) into a normalised list.
     *
     * @return list<string>|null returns null when an invalid value was provided (already reported)
     */
    private function parseFailOn(string $raw, SymfonyStyle $io): ?array
    {
        $levels = StringUtility::splitCsv($raw);
        if (in_array('any', $levels, true)) {
            $levels = ['orphan', 'orphan-uncertain', 'missing'];
        }

        foreach ($levels as $level) {
            if (!in_array($level, ['orphan', 'orphan-uncertain', 'missing'], true)) {
                $io->error(sprintf('Invalid --fail-on value "%s". Allowed: orphan, orphan-uncertain, missing, any.', $level));

                return null;
            }
        }

        return $levels;
    }
}
