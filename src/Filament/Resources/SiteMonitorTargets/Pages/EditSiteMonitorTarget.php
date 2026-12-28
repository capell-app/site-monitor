<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\Pages;

use Capell\SiteMonitor\Actions\AuthoriseSiteMonitorTargetSiteAction;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\SiteMonitorTargetResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditSiteMonitorTarget extends EditRecord
{
    protected static string $resource = SiteMonitorTargetResource::class;

    protected ?bool $hasDatabaseTransactions = true;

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
