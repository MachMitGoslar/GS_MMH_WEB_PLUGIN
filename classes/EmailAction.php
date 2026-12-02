<?php

namespace GsMmh\WebPlugin;

use tobimori\DreamForm\Actions\EmailAction as DreamFormEmailAction;
use tobimori\DreamForm\Models\FormPage;

/**
 * DreamForm only sends the submitted fields as long as the email has no text of its own.
 * This action adds them below the text and lets editors choose which ones.
 */
class EmailAction extends DreamFormEmailAction
{
    public static function blueprint(): array
    {
        $blueprint = parent::blueprint();
        $fields = [];

        foreach ($blueprint['fields'] as $name => $field) {
            $fields[$name] = $field;

            if ($name === 'fieldTemplate') {
                $fields += self::includedFieldsBlueprint();
            }
        }

        $blueprint['fields'] = $fields;

        return $blueprint;
    }

    /** Which fields are listed: `all`, `selected` or `none`. */
    public function fieldsMode(): string
    {
        $mode = $this->block()->fieldsMode()->value();

        if (in_array($mode, ['all', 'selected', 'none'], true)) {
            return $mode;
        }

        // automatic: the team gets everything, a confirmation to the sender stays as written
        return $this->block()->sendTo()->toObject()->type()->value() === 'dynamic' ? 'none' : 'all';
    }

    protected function body(): array|null
    {
        $template = (string) $this->block()->fieldTemplate()->value();
        $mode = $this->fieldsMode();
        $hasText = trim(strip_tags($template)) !== '';

        // without a text DreamForm's own template lists all fields
        if (!$hasText && $this->block()->fieldsMode()->isEmpty()) {
            return null;
        }

        $html = !$hasText
            ? '<p>' . tt('dreamform.actions.email.defaultTemplate.text', null, [
                'form' => esc($this->form()->title()->value()),
            ]) . '</p>'
            : $this->submission()->replacePlaceholders($template);

        return $this->formatEmailBody($html . $this->fieldsHtml($mode, $template));
    }

    private function fieldsHtml(string $mode, string $template): string
    {
        if ($mode === 'none') {
            return '';
        }

        $selected = $this->block()->includedFields()->split();
        $used = MailFields::usedIn($template);
        $fields = [];

        foreach ($this->form()->formFields() as $field) {
            $isListed = $mode === 'selected'
                ? in_array($field->id(), $selected, true)
                : !in_array($field->key(), $used, true);

            if ($field::hasValue() && $isListed) {
                $fields[] = $field;
            }
        }

        $submission = $this->submission();

        return MailFields::html(
            MailFields::rows($fields, fn ($field) => $submission->valueFor($field->key())),
        );
    }

    private static function includedFieldsBlueprint(): array
    {
        return [
            'fieldsMode' => [
                'label' => 'Formularfelder unter dem Text',
                'type' => 'select',
                'placeholder' => 'Automatisch (Team: alle, Absender:in: keine)',
                'width' => '1/2',
                'options' => [
                    'all' => 'Alle Felder',
                    'selected' => 'Ausgewählte Felder',
                    'none' => 'Keine',
                ],
                'help' => 'Felder, die schon im Text stehen, werden bei „Automatisch“ und „Alle Felder“ '
                    . 'nicht wiederholt.',
            ],
            'includedFields' => [
                'label' => 'Diese Felder mitsenden',
                'type' => 'multiselect',
                'options' => FormPage::getFields(),
                'width' => '1/2',
                'when' => [
                    'fieldsMode' => 'selected',
                ],
            ],
        ];
    }
}
