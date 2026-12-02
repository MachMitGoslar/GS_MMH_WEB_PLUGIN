<?php

namespace GsMmh\WebPlugin;

use Kirby\Content\Field as ContentField;
use Kirby\Toolkit\Str;
use tobimori\DreamForm\Fields\Field;

/** Lists the submitted form fields for an email: label and readable value per field. */
final class MailFields
{
    private const EMPTY_VALUE = '—';

    /**
     * Keys of the fields an editor already placed in the text as `{{ key }}`.
     *
     * @return list<string>
     */
    public static function usedIn(string $template): array
    {
        preg_match_all('/{{\s*(.*?)\s*}}/', $template, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @param iterable<Field> $fields
     * @param callable(Field): ?ContentField $valueOf
     * @return list<array{label: string, value: string}>
     */
    public static function rows(iterable $fields, callable $valueOf): array
    {
        $rows = [];

        foreach ($fields as $field) {
            $rows[] = [
                'label' => self::label($field),
                'value' => self::value($field, $valueOf($field)),
            ];
        }

        return $rows;
    }

    /**
     * The tags are limited to what DreamForm turns into line breaks for the plain text version.
     *
     * @param list<array{label: string, value: string}> $rows
     */
    public static function html(array $rows): string
    {
        $html = '';

        foreach ($rows as $row) {
            $value = preg_replace('/\R/u', '<br>', Str::esc($row['value'], 'html'));
            $colon = preg_match('/[?!.]$/', $row['label']) === 1 ? '' : ':';
            // the empty paragraph is the blank line of the plain text version
            $html .= '<p></p><p><strong>' . Str::esc($row['label'], 'html') . $colon . '</strong><br>' . $value . '</p>';
        }

        return $html;
    }

    private static function label(Field $field): string
    {
        $label = trim((string) $field->block()->label()->value());

        if ($label !== '') {
            return rtrim($label, ':');
        }

        // checkboxes often have no label, their options say it all
        return $field::type() === 'checkbox' ? 'Auswahl' : $field->key();
    }

    private static function value(Field $field, ?ContentField $content): string
    {
        if ($field::type() === 'file-upload') {
            return self::fileNames($field, $content);
        }

        $value = $content?->value();
        $value = is_scalar($value) ? trim((string) $value) : '';
        $options = self::options($field);

        if ($options !== []) {
            // only options of this field: two checkbox fields may share one key
            $chosen = $field::type() === 'checkbox' ? Str::split($value, ',') : [$value];
            $value = implode("\n", array_values(array_intersect_key($options, array_flip($chosen))));
        }

        return $value === '' ? self::EMPTY_VALUE : $value;
    }

    /** @return array<string, string> value => text */
    private static function options(Field $field): array
    {
        if ($field::type() === 'pages' && method_exists($field, 'options')) {
            return $field->options();
        }

        if (!in_array($field::type(), ['checkbox', 'radio', 'select'], true)) {
            return [];
        }

        $options = [];

        foreach ($field->block()->options()->toStructure() as $option) {
            $value = $option->content()->get('value')->value();
            // option labels come from a writer field and contain HTML
            $label = trim(html_entity_decode(strip_tags((string) $option->content()->get('label')->value())));
            $options[$value] = $label !== '' ? $label : $value;
        }

        return $options;
    }

    /** Uploads are either files of the submission (earlier step) or still PHP uploads of this request. */
    private static function fileNames(Field $field, ?ContentField $content): string
    {
        $stored = $content?->value();

        if (is_string($stored) && str_contains($stored, 'file://')) {
            $names = array_values($content->toFiles()->map(fn ($file) => $file->filename())->data());
        } else {
            $uploads = $field->value()->value();
            $names = [];

            foreach (is_array($uploads) ? $uploads : [] as $upload) {
                if (is_array($upload) && ($upload['error'] ?? null) === UPLOAD_ERR_OK) {
                    $names[] = (string) $upload['name'];
                }
            }
        }

        return $names === [] ? self::EMPTY_VALUE : implode("\n", $names);
    }
}
