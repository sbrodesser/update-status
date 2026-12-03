<?php

declare(strict_types=1);

use Sbrodesser\UpdateStatus\Report\UpdateStatusReport;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Reports\StatusProviderInterface;

return static function (ContainerConfigurator $configurator): void {
    if (!interface_exists(StatusProviderInterface::class)) {
        return;
    }
    $configurator->services()
        ->set(UpdateStatusReport::class)
        ->autowire()
        ->autoconfigure();
};
