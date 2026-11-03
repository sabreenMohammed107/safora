<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Models\HaccpForm;

/**
 * Fills missing English in forms from an Arabic → English glossary (data/eib_translations.csv,
 * columns `ar,en`). Only empty English is filled — text an admin translated is never overwritten.
 */
class FormTranslator
{
    public const string DEFAULT_GLOSSARY = 'database/seeders/data/eib_translations.csv';

    /**
     * @return array<string, string> Arabic → English
     */
    public static function load(string $path): array
    {
        if (! is_readable($path)) {
            return [];
        }

        $glossary = [];
        $handle = fopen($path, 'r');
        fgetcsv($handle, escape: '');

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if (count($row) >= 2 && trim($row[0]) !== '' && trim($row[1]) !== '') {
                $glossary[trim($row[0])] = trim($row[1]);
            }
        }

        fclose($handle);

        return $glossary;
    }

    /**
     * Translates the form's title, frequency and every `{ar, en}` text inside its config.
     *
     * @param  array<string, string>  $glossary
     * @return int how many texts were filled (the form is saved when > 0)
     */
    public function translate(HaccpForm $form, array $glossary): int
    {
        $filled = 0;

        foreach (['title', 'frequency'] as $attribute) {
            $arabic = trim((string) $form->getTranslation($attribute, 'ar', false));

            if ($arabic !== '' && blank($form->getTranslation($attribute, 'en', false)) && isset($glossary[$arabic])) {
                $form->setTranslation($attribute, 'en', $glossary[$arabic]);
                $filled++;
            }
        }

        $config = $this->walk($form->config, $glossary, $filled);

        if ($filled > 0) {
            $form->config = $config;
            $form->save();
        }

        return $filled;
    }

    /**
     * @param  array<mixed>  $node
     * @param  array<string, string>  $glossary
     * @return array<mixed>
     */
    private function walk(array $node, array $glossary, int &$filled): array
    {
        if (array_key_exists('ar', $node) && array_key_exists('en', $node) && is_string($node['ar'])) {
            $arabic = trim($node['ar']);

            if (blank($node['en']) && isset($glossary[$arabic])) {
                $node['en'] = $glossary[$arabic];
                $filled++;
            }
        }

        foreach ($node as $key => $child) {
            if (is_array($child)) {
                $node[$key] = $this->walk($child, $glossary, $filled);
            }
        }

        return $node;
    }
}
