<?php

use GsMmh\WebPlugin\MailFields;
use Kirby\Cms\Block;
use Kirby\Content\Field as ContentField;
use PHPUnit\Framework\TestCase;
use tobimori\DreamForm\Fields\Field;

/** The field list below the text of a form email. */
final class MailFieldsTest extends TestCase
{
    private static function field(string $type, array $content, mixed $value = null): Field
    {
        $block = new Block(['id' => 'id-' . $type, 'type' => $type . '-field', 'content' => $content]);
        $value = new ContentField(null, 'value', $value);

        return match ($type) {
            'checkbox' => new class ($block, $value) extends Field {
                public const TYPE = 'checkbox';

                public static function blueprint(): array
                {
                    return [];
                }
            },
            'file-upload' => new class ($block, $value) extends Field {
                public const TYPE = 'file-upload';

                public static function blueprint(): array
                {
                    return [];
                }
            },
            default => new class ($block, $value) extends Field {
                public const TYPE = 'text';

                public static function blueprint(): array
                {
                    return [];
                }
            },
        };
    }

    private static function row(Field $field): array
    {
        return MailFields::rows([$field], fn (Field $field) => $field->value())[0];
    }

    public function testPlaceholdersOfTheTextAreFound(): void
    {
        $this->assertSame(
            ['name', 'e_mail'],
            MailFields::usedIn('<p>{{ name }} <span data-field="{{ e_mail }}">{{e_mail}}</span> {{ name }}</p>'),
        );
        $this->assertSame([], MailFields::usedIn('<p>Hallo Team</p>'));
    }

    public function testLabelAndValue(): void
    {
        $this->assertSame(
            ['label' => 'Dein Name', 'value' => 'Anna'],
            self::row(self::field('text', ['key' => 'name', 'label' => 'Dein Name:'], 'Anna')),
        );
        $this->assertSame(
            ['label' => 'mein_feld', 'value' => '—'],
            self::row(self::field('text', ['key' => 'mein-feld'])),
        );
    }

    public function testCheckboxesShowTheTextOfTheChosenOptionsOnly(): void
    {
        $options = [
            ['value' => 'infos', 'label' => '<b>mehr</b> Infos<br>'],
            ['value' => 'kontakt', 'label' => ''],
            ['value' => 'mitmachen', 'label' => 'mitmachen'],
        ];

        // "dsgvo" belongs to a second checkbox field with the same key
        $this->assertSame(
            ['label' => 'Auswahl', 'value' => "mehr Infos\nkontakt"],
            self::row(self::field('checkbox', ['options' => $options], 'infos,kontakt,dsgvo')),
        );
        $this->assertSame('—', self::row(self::field('checkbox', ['options' => $options], ''))['value']);
    }

    public function testUploadsAreListedByName(): void
    {
        $uploads = [
            ['name' => 'plan.pdf', 'error' => UPLOAD_ERR_OK],
            ['name' => '', 'error' => UPLOAD_ERR_NO_FILE],
        ];

        $this->assertSame('plan.pdf', self::row(self::field('file-upload', ['label' => 'Datei'], $uploads))['value']);
        $this->assertSame('—', self::row(self::field('file-upload', ['label' => 'Datei'], []))['value']);
    }

    public function testHtmlIsEscapedAndKeepsLineBreaks(): void
    {
        $this->assertSame(
            '<p></p><p><strong>A &amp; B:</strong><br>eins<br>&lt;b&gt;zwei&lt;/b&gt;</p>',
            MailFields::html([['label' => 'A & B', 'value' => "eins\r\n<b>zwei</b>"]]),
        );
        $this->assertStringContainsString(
            '<strong>Wie heißt du?</strong>',
            MailFields::html([['label' => 'Wie heißt du?', 'value' => 'Anna']]),
        );
    }
}
