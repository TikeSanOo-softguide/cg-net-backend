<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Spatie\Activitylog\Models\Activity;

class ActivityLogExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private readonly Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function headings(): array
    {
        return ['Actor', 'Device name', 'IP Address', 'Event', 'Action', 'Subject', 'Log', 'Occurred At', 'Metadata'];
    }

    public function map(mixed $activity): array
    {
        /** @var Activity $activity */
        $properties = $activity->properties?->all() ?? [];
        $ipAddress = $properties['ip_address'] ?? $properties['ip'] ?? null;

        return [
            $activity->causer?->username ?? 'System',
            is_string($properties['device_name'] ?? null) ? $properties['device_name'] : '',
            is_string($ipAddress) ? $ipAddress : '',
            $activity->event ?? '',
            $activity->description,
            $this->subject($activity),
            $activity->log_name ?? '',
            $activity->created_at?->toDateTimeString() ?? '',
            json_encode($properties, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '',
        ];
    }

    private function subject(Activity $activity): string
    {
        if (!$activity->subject_type || !$activity->subject_id) {
            return '';
        }

        return class_basename($activity->subject_type) . ' #' . $activity->subject_id;
    }
}
