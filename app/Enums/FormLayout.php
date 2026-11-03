<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The ten form layout archetypes of the form studio (01_ADMIN.md §B). The layout decides the
 * shape of a form's config, its print view and the record fields it becomes (LayoutConverter).
 */
enum FormLayout: string
{
    case EibLog = 'eib_log';
    case Simple = 'simple';
    case DatedGrid = 'dated_grid';
    case MatrixMonth = 'matrix_month';
    case AuditSections = 'audit_sections';
    case ReportEntry = 'report_entry';
    case ReferenceTable = 'reference_table';
    case TagCard = 'tag_card';
    case SiteMap = 'site_map';
    case TrendReport = 'trend_report';

    public function label(): string
    {
        return __('forms.layouts.'.$this->value.'.label');
    }

    public function description(): string
    {
        return __('forms.layouts.'.$this->value.'.description');
    }

    public function icon(): string
    {
        return match ($this) {
            self::EibLog => 'fa-table-list',
            self::Simple => 'fa-list-check',
            self::DatedGrid => 'fa-calendar-days',
            self::MatrixMonth => 'fa-table-cells',
            self::AuditSections => 'fa-clipboard-check',
            self::ReportEntry => 'fa-file-pen',
            self::ReferenceTable => 'fa-table',
            self::TagCard => 'fa-tag',
            self::SiteMap => 'fa-map-location-dot',
            self::TrendReport => 'fa-chart-line',
        };
    }

    /**
     * Field types the layout's columns/fields may use in the studio.
     *
     * @return list<FieldType>
     */
    public function fieldTypes(): array
    {
        return match ($this) {
            self::Simple, self::ReportEntry => FieldType::cases(),
            self::EibLog => [FieldType::Text, FieldType::Number, FieldType::Date, FieldType::Time, FieldType::Select, FieldType::Check, FieldType::Signature],
            self::DatedGrid => [FieldType::Text, FieldType::Number, FieldType::Check, FieldType::Signature],
            self::TagCard => [FieldType::Text, FieldType::Number, FieldType::Select, FieldType::Check],
            default => [],
        };
    }
}
