<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A column/field type in a form's config, as chosen in the studio. LayoutConverter maps each to
 * the record input it becomes (check → pass/fail, signature → sign, temp → number in °C …).
 */
enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Time = 'time';
    case Textarea = 'textarea';
    case Select = 'select';
    case Check = 'check';
    case Signature = 'signature';
    case Photo = 'photo';
    case Temp = 'temp';

    public function label(): string
    {
        return __('forms.field_types.'.$this->value);
    }

    /**
     * The record input type this field becomes.
     */
    public function inputType(): string
    {
        return match ($this) {
            self::Check => 'passfail',
            self::Signature => 'sign',
            self::Temp => 'number',
            self::Photo => 'text',
            default => $this->value,
        };
    }
}
