<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Command;

use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\UpdateResult;
use Sbrodesser\UpdateStatus\Service\UpdateService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand(
    name: 'update-status:update',
    description: 'Fetches the latest TYPO3 releases and support periods from get.typo3.org.',
)]
final class UpdateCommand extends Command
{
    public function __construct(
        private readonly UpdateService $updateService,
        private readonly StatusProvider $statusProvider,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Fetch even if the stored data is still up to date.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $force = (bool)$input->getOption('force');
            $result = $this->updateService->update($force);
        } catch (ApiException $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        $message = match ($result) {
            UpdateResult::Updated => 'Release data updated.',
            UpdateResult::Current => 'Release data is current, nothing fetched (use --force to fetch anyway).',
            UpdateResult::WaitingForRetry => 'The last update failed or is still running, nothing fetched (use --force to try again now).',
            UpdateResult::Locked => 'Another process is already updating the release data, nothing fetched.',
        };
        $io->writeln($message);
        $status = $this->statusProvider->getInstalledVersionStatus();
        if ($status instanceof InstalledVersionStatus) {
            $installedVersion = $status->installedVersion . ($status->isElts ? ' (ELTS)' : '');
            $io->definitionList(
                ['Installed version' => $installedVersion],
                ['Latest release' => $status->latestRelease->version ?? '-'],
                ['Remaining days of support' => $status->remainingDays ?? '-'],
            );
        }
        return Command::SUCCESS;
    }
}
