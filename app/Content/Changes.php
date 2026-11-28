<?php

namespace App\Content;

/**
 * What one save changed in a section, field by field, described by what
 * differs rather than by two whole values: a text field keeps its before and
 * after (the page highlights the words that changed), a list says which items
 * were added, removed or changed, and the long or technical fields (the legal
 * text, the map) get a short note.
 */
final class Changes
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array<string, mixed>>
     */
    public static function between(Section $section, array $before, array $after): array
    {
        $changes = [];

        foreach ($section->fieldLabels() as $field => $label) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;

            if ($old == $new) {
                continue;
            }

            $changes[] = ['field' => $label, ...self::describe($section, $field, $old, $new)];
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function describe(Section $section, string $field, mixed $old, mixed $new): array
    {
        // Too long, or not words at all, to compare word by word.
        if ($field === 'body' || $field === 'map_embed_url') {
            $before = $section->describe($field, $old);
            $after = $section->describe($field, $new);

            return ['kind' => 'note', 'text' => $before === $after ? $after : "{$before} → {$after}"];
        }

        if (is_array($old) || is_array($new)) {
            return self::lists((array) $old, (array) $new);
        }

        return ['kind' => 'text', 'before' => (string) $old, 'after' => (string) $new];
    }

    /**
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @return array<string, mixed>
     */
    private static function lists(array $old, array $new): array
    {
        $keyed = fn (array $list): array => array_is_list($list)
            ? collect($list)->mapWithKeys(fn ($item) => is_array($item)
                // Titled items (services, benefits) are matched by their title.
                ? [(string) ($item['title'] ?? '') => (string) ($item['text'] ?? '')]
                : [(string) $item => (string) $item])->all()
            // Named entries (social links) are matched by name.
            : array_map(fn ($value) => is_scalar($value) ? (string) $value : '', $list);

        $before = array_filter($keyed($old), fn ($value, $key) => $key !== '' || $value !== '', ARRAY_FILTER_USE_BOTH);
        $after = array_filter($keyed($new), fn ($value, $key) => $key !== '' || $value !== '', ARRAY_FILTER_USE_BOTH);
        $named = ! array_is_list($old) || ! array_is_list($new);

        $added = [];
        $removed = [];
        $changed = [];

        foreach ($after as $key => $value) {
            if (! array_key_exists($key, $before) || ($named && $before[$key] === '' && $value !== '')) {
                $added[] = self::item((string) $key, $value);
            } elseif ($before[$key] !== $value) {
                $named && $value === ''
                    ? $removed[] = self::item((string) $key, $before[$key])
                    : $changed[] = ['label' => (string) $key, 'before' => $before[$key], 'after' => $value];
            }
        }

        foreach ($before as $key => $value) {
            if (! array_key_exists($key, $after) && $value !== '') {
                $removed[] = self::item((string) $key, $value);
            }
        }

        return ['kind' => 'list', 'added' => $added, 'removed' => $removed, 'changed' => $changed];
    }

    private static function item(string $key, string $value): string
    {
        return $key === $value || $value === '' ? $key : "{$key}: {$value}";
    }
}
