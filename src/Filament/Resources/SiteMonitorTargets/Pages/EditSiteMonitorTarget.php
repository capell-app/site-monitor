<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\Pages;

use Capell\SiteMonitor\Actions\AuthoriseSiteMonitorTargetSiteAction;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\SiteMonitorTargetResource;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditSiteMonitorTarget extends EditRecord
{
    protected static string $resource = SiteMonitorTargetResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    /** @return array<int, Action> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(__('capell-site-monitor::package.actions.delete_help'))
                // Site Discovery adds its addresses again on the next run, so those are switched off instead.
                ->hidden(static fn (SiteMonitorTarget $record): bool => $record->source_package !== null
                    && config('capell-site-monitor.site_discovery_auto_targets_enabled', false) === true),
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        AuthoriseSiteMonitorTargetSiteAction::run(is_numeric($data['site_id'] ?? null) ? (int) $data['site_id'] : null);

        return $data;
    }

    /** @param array<string, mixed> $data */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);
        // The next save must compare the details with what is stored now.
        $this->refreshFormData(['metadata']);

        return $record;
    }
}
