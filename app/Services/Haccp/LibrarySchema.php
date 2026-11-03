<?php

declare(strict_types=1);

namespace App\Services\Haccp;

/**
 * Column schemas of the JSON tables inside the HACCP libraries (Sprint 6): the per-product sections of
 * a plan template, the shared plan sections (haccp_plan_refs) and the eleven traceability tabs.
 * A column is `text`, `textarea`, `number`, `date`, `time`, `datetime` or `select`; translatable columns
 * store `{"ar","en"}`, the others a plain value. Labels come from lang/{ar,en}/library.php.
 *
 * @phpstan-type Column array{key: string, type: string, translatable: bool, options?: list<string>}
 */
final class LibrarySchema
{
    /**
     * The 13 sections of a HACCP plan in order, and where each one's content lives.
     *
     * @var array<string, array{icon: string, source: 'template'|'ref', table?: string}>
     */
    public const array PLAN_SECTIONS = [
        'doc' => ['icon' => 'fa-file-shield', 'source' => 'template'],
        'team' => ['icon' => 'fa-people-group', 'source' => 'ref', 'table' => 'team'],
        'product' => ['icon' => 'fa-box-open', 'source' => 'template', 'table' => 'product'],
        'flow' => ['icon' => 'fa-diagram-project', 'source' => 'template', 'table' => 'flow'],
        'method' => ['icon' => 'fa-scale-balanced', 'source' => 'ref', 'table' => 'method'],
        'hazards' => ['icon' => 'fa-biohazard', 'source' => 'template', 'table' => 'hazards'],
        'decision' => ['icon' => 'fa-code-branch', 'source' => 'ref', 'table' => 'decision'],
        'ccp' => ['icon' => 'fa-crosshairs', 'source' => 'template', 'table' => 'ccps'],
        'oprp' => ['icon' => 'fa-gears', 'source' => 'template', 'table' => 'oprps'],
        'prp' => ['icon' => 'fa-list-check', 'source' => 'ref', 'table' => 'prp'],
        'monitor' => ['icon' => 'fa-clipboard-list', 'source' => 'ref', 'table' => 'monitor'],
        'verify' => ['icon' => 'fa-stamp', 'source' => 'ref', 'table' => 'verify'],
        'deviation' => ['icon' => 'fa-triangle-exclamation', 'source' => 'ref', 'table' => 'deviation'],
    ];

    /**
     * Hazard classes of the hazard analysis (values stored; labels translated).
     *
     * @var list<string>
     */
    public const array CONTROL_OUTCOMES = ['CCP', 'OPRP', 'PRP'];

    /**
     * @return array<string, list<Column>>
     */
    public static function planTables(): array
    {
        return [
            'product' => [self::text('item'), self::area('value')],
            'flow' => [self::text('step')],
            'hazards' => [
                self::text('step'), self::select('type', ['biological', 'chemical', 'physical', 'allergen']), self::area('hazard'),
                self::number('s'), self::number('l'), self::area('controls'),
                self::select('cls', self::CONTROL_OUTCOMES), self::area('justification'),
            ],
            'ccps' => [
                self::plain('id'), self::text('step'), self::area('hazard'), self::area('limit'), self::area('monitoring'),
                self::text('responsible'), self::area('correction'), self::area('verification'), self::plain('record'), self::area('revalidation'),
            ],
            'oprps' => [
                self::plain('id'), self::text('step'), self::area('hazard'), self::area('criteria'), self::area('monitoring'),
                self::text('responsible'), self::area('action'), self::area('verification'), self::plain('record'),
            ],
        ];
    }

    /**
     * Shared plan sections (haccp_plan_refs), plus the hazard bank used by the CCP/OPRP library.
     *
     * @return array<string, list<Column>>
     */
    public static function refTables(): array
    {
        return [
            'team' => [self::text('role'), self::text('title'), self::area('qualification'), self::area('responsibilities'), self::text('backup'), self::text('evidence')],
            'method' => [self::text('el'), self::area('def'), self::area('scale'), self::area('rule')],
            'decision' => [self::text('state'), self::text('control'), self::text('next'), self::text('outcome')],
            'prp' => [self::text('name'), self::area('controls'), self::text('frequency')],
            'monitor' => [self::text('label')],
            'verify' => [self::text('type'), self::area('activity'), self::area('criterion'), self::text('freq'), self::text('owner'), self::plain('record'), self::area('onFail')],
            'deviation' => [self::text('label')],
            'hazards' => [self::plain('code'), self::select('group', ['biological', 'chemical', 'physical', 'allergen', 'halal']), self::text('name'), self::text('subtype')],
        ];
    }

    /**
     * The eleven traceability & recall tabs (prototype 6_TraceabilityRecall.html). Their sample rows are
     * demo data in the form the client fills in, so cells are plain (not translated).
     *
     * @return array<string, array{code: string, mode: 'cards'|'table', icon: string, fields: list<Column>}>
     */
    public static function traceTabs(): array
    {
        $t = fn (string $key, string $type = 'text', array $options = []): array => ['key' => $key, 'type' => $type, 'translatable' => false, ...($options !== [] ? ['options' => $options] : [])];

        return [
            'tr01' => ['code' => 'TR-F01', 'mode' => 'cards', 'icon' => 'fa-truck-ramp-box', 'fields' => [
                $t('batchCode'), $t('productSize'), $t('prodDate', 'date'), $t('mainSupplier'), $t('supplierBatch'), $t('receivedDate', 'date'),
                $t('receivedQty'), $t('receiptStatus', 'select', ['accepted', 'rejected', 'under_inspection']), $t('packagingBatch'), $t('closureBatch'),
                $t('labelBatch'), $t('supervisor'), $t('notes', 'textarea'),
            ]],
            'tr02' => ['code' => 'TR-F02', 'mode' => 'table', 'icon' => 'fa-people-carry-box', 'fields' => [
                $t('batchCode'), $t('customer'), $t('city'), $t('invoiceNo'), $t('date', 'date'), $t('qty', 'number'), $t('contact'),
            ]],
            'tr03' => ['code' => 'TR-F03', 'mode' => 'cards', 'icon' => 'fa-triangle-exclamation', 'fields' => [
                $t('incidentNo'), $t('reportedAt', 'datetime'), $t('source'), $t('hazardDesc', 'textarea'), $t('batchCode'),
                $t('isDistributed', 'select', ['yes', 'no']), $t('riskClass', 'select', ['low', 'medium', 'high', 'severe']),
                $t('initialDecision', 'textarea'), $t('teamLeader'), $t('mgmtApproval'),
            ]],
            'tr04' => ['code' => 'TR-F04', 'mode' => 'table', 'icon' => 'fa-lock', 'fields' => [
                $t('location'), $t('qtyOnHand', 'number'), $t('holdStatus', 'select', ['held', 'under_review', 'released']),
                $t('holdTag', 'select', ['yes', 'no']), $t('responsible'), $t('dateTime', 'datetime'),
            ]],
            'tr05' => ['code' => 'TR-F05', 'mode' => 'table', 'icon' => 'fa-phone-volume', 'fields' => [
                $t('time', 'datetime'), $t('party'), $t('channel'), $t('message', 'textarea'), $t('response'), $t('responsible'),
            ]],
            'tr06' => ['code' => 'TR-F06', 'mode' => 'table', 'icon' => 'fa-scale-balanced', 'fields' => [
                $t('item'), $t('category', 'select', ['batch_production', 'site_stock', 'distributed', 'recovered', 'consumed', 'other']),
                $t('qty', 'number'), $t('source'),
            ]],
            'tr07' => ['code' => 'TR-F07', 'mode' => 'table', 'icon' => 'fa-stamp', 'fields' => [
                $t('checkItem'), $t('result'), $t('verdict', 'select', ['passed', 'follow_up', 'incomplete']),
            ]],
            'tr08' => ['code' => 'TR-F08', 'mode' => 'table', 'icon' => 'fa-list-check', 'fields' => [
                $t('problem', 'textarea'), $t('rootCause', 'textarea'), $t('action', 'textarea'), $t('responsible'),
                $t('dueDate', 'date'), $t('verification'), $t('status', 'select', ['open', 'in_progress', 'closed']),
            ]],
            'tr09' => ['code' => 'TR-F09', 'mode' => 'cards', 'icon' => 'fa-vial-circle-check', 'fields' => [
                $t('testNo'), $t('testDate', 'date'), $t('startTime', 'time'), $t('traceCompleteTime', 'time'), $t('commCompleteTime', 'time'),
                $t('traceRate', 'number'), $t('balanceRate', 'number'), $t('controlRate', 'number'),
                $t('overallResult', 'select', ['passed', 'passed_with_improvements', 'incomplete']),
                $t('keyImprovements', 'textarea'), $t('closureDecision', 'textarea'),
            ]],
            'tr10' => ['code' => 'TR-F10', 'mode' => 'cards', 'icon' => 'fa-envelope-open-text', 'fields' => [
                $t('date', 'date'), $t('customerName'), $t('productName'), $t('size'), $t('batchNo'), $t('qtySent'),
                $t('reason', 'textarea'), $t('responsibleName'), $t('phone'),
            ]],
            'tr11' => ['code' => 'TR-F11', 'mode' => 'table', 'icon' => 'fa-clipboard-check', 'fields' => [
                $t('item', 'textarea'), $t('yesNo', 'select', ['yes', 'no']), $t('evidence'),
            ]],
        ];
    }

    /**
     * @return Column
     */
    private static function text(string $key): array
    {
        return ['key' => $key, 'type' => 'text', 'translatable' => true];
    }

    /**
     * @return Column
     */
    private static function area(string $key): array
    {
        return ['key' => $key, 'type' => 'textarea', 'translatable' => true];
    }

    /**
     * @return Column
     */
    private static function plain(string $key): array
    {
        return ['key' => $key, 'type' => 'text', 'translatable' => false];
    }

    /**
     * @return Column
     */
    private static function number(string $key): array
    {
        return ['key' => $key, 'type' => 'number', 'translatable' => false];
    }

    /**
     * @param  list<string>  $options
     * @return Column
     */
    private static function select(string $key, array $options): array
    {
        return ['key' => $key, 'type' => 'select', 'translatable' => false, 'options' => $options];
    }
}
