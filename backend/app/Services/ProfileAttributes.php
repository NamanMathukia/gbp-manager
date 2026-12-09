<?php

// Maps Google attribute definitions to editor controls and validates the resulting attribute patch.
namespace App\Services;

use InvalidArgumentException;

final class ProfileAttributes
{
    public static function describe(array $definitions, array $existing): array
    {
        $values = [];
        foreach ($existing as $row) $values[self::id($row['name'] ?? '')] = $row;
        $result = [];
        foreach ($definitions as $definition) {
            $id = self::id($definition['parent'] ?? '');
            $type = $definition['valueType'] ?? '';
            if ($type === 'URL') $type = 'URI';
            if ($id === '' || !empty($definition['deprecated']) || !empty($definition['readOnly'])
                || !in_array($type, ['BOOL', 'ENUM', 'REPEATED_ENUM', 'URI'], true)) continue;
            $row = $values[$id] ?? [];
            $result[] = [
                'id' => $id, 'type' => $type, 'label' => $definition['displayName'] ?? $id,
                'group' => $definition['groupDisplayName'] ?? 'Other attributes',
                'repeatable' => !empty($definition['repeatable']),
                'options' => $definition['valueMetadata'] ?? [],
                'value' => match ($type) {
                    'URI' => $row['uriValues'][0]['uri'] ?? null,
                    'REPEATED_ENUM' => $row['repeatedEnumValue'] ?? null,
                    default => !empty($definition['repeatable']) ? ($row['values'] ?? null) : ($row['values'][0] ?? null),
                },
            ];
        }
        return $result;
    }

    public static function patch(array $changes, array $current): array
    {
        if (!$changes || count($changes) > 100) throw new InvalidArgumentException('Choose between 1 and 100 attributes.');
        // Attribute availability and allowed values come from Google's metadata for this profile.
        $definitions = array_column($current, null, 'id');
        $rows = [];
        $mask = [];
        foreach ($changes as $id => $value) {
            if (!isset($definitions[$id])) throw new InvalidArgumentException('An attribute is unavailable for this profile.');
            $definition = $definitions[$id];
            $name = 'attributes/' . $id;
            $mask[] = $name;
            // A masked but omitted attribute resets it on Google.
            if ($value === null || $value === '') continue;
            $row = ['name' => $name];
            $options = array_column($definition['options'], 'value');
            switch ($definition['type']) {
                case 'BOOL':
                    if (!is_bool($value)) throw new InvalidArgumentException('Choose Yes or No.');
                    $row['values'] = [$value];
                    break;
                case 'ENUM':
                    $choices = $definition['repeatable'] && is_array($value) ? $value : [$value];
                    self::choices($choices, $options);
                    $row['values'] = $choices;
                    break;
                case 'REPEATED_ENUM':
                    if (!is_array($value) || array_is_list($value) || array_diff(array_keys($value), ['setValues', 'unsetValues'])) {
                        throw new InvalidArgumentException('Choose valid attribute options.');
                    }
                    $set = $value['setValues'] ?? [];
                    $unset = $value['unsetValues'] ?? [];
                    self::choices($set, $options);
                    self::choices($unset, $options);
                    if (array_intersect($set, $unset)) throw new InvalidArgumentException('An attribute option cannot be both Yes and No.');
                    $row['repeatedEnumValue'] = ['setValues' => $set, 'unsetValues' => $unset];
                    break;
                case 'URI':
                    if (!is_string($value) || strlen($value) > 512 || !self::allowedUri($id, $value)) {
                        throw new InvalidArgumentException('Enter a valid link for this attribute.');
                    }
                    $row['uriValues'] = [['uri' => $value]];
                    break;
            }
            $rows[] = $row;
        }
        return [$rows, $mask];
    }

    private static function choices(mixed $values, array $options): void
    {
        if (!is_array($values) || !array_is_list($values) || count($values) > count($options)) {
            throw new InvalidArgumentException('Choose valid attribute options.');
        }
        foreach ($values as $value) {
            if (!in_array($value, $options, true)) throw new InvalidArgumentException('Choose valid attribute options.');
        }
    }

    private static function allowedUri(string $id, string $uri): bool
    {
        return match ($id) {
            'url_text_messaging' => (bool) preg_match('/^sms:\+?\d{6,15}$/D', $uri),
            'url_whatsapp' => (bool) preg_match('#^https://(?:wa\.me/\d{6,15}(?:\?[^\s]*)?|api\.whatsapp\.com/send\?[^\s]+)$#D', $uri),
            default => filter_var($uri, FILTER_VALIDATE_URL) !== false && in_array(parse_url($uri, PHP_URL_SCHEME), ['https', 'http'], true),
        };
    }

    private static function id(string $name): string
    {
        $name = str_starts_with($name, 'attributes/') ? substr($name, 11) : $name;
        return preg_match('/^[a-z0-9_]+$/D', $name) ? $name : '';
    }
}
