<?php

namespace App\Domain\Pantry;

use Illuminate\Support\Facades\Lang;

/**
 * Moves contract errors (keyed by dot path of the operation, e.g. "data.count") onto the
 * fields of a form, with the field label in place of the path inside the message.
 */
final class ContractErrorMap
{
    /**
     * Form key of the errors whose path has no field in the form.
     */
    public const GENERAL = 'general';

    /**
     * @param  array<string, list<string>>  $errors  Contract errors, e.g. WebResult::errors().
     * @param  array<string, string>  $fieldMap  Contract path => form field, e.g. ['data.count' => 'count'].
     * @return array<string, list<string>> Messages by form field; unmapped paths under GENERAL, last.
     */
    public static function toForm(array $errors, array $fieldMap): array
    {
        $form = [];
        $general = [];

        foreach ($errors as $path => $messages) {
            $messages = array_map(fn (string $message): string => self::relabel($message, (string) $path), $messages);

            if (isset($fieldMap[$path])) {
                $field = $fieldMap[$path];
                $form[$field] = array_values(array_unique([...($form[$field] ?? []), ...$messages]));
            } else {
                $general = [...$general, ...$messages];
            }
        }

        if ($general !== []) {
            $form[self::GENERAL] = array_values(array_unique($general));
        }

        return $form;
    }

    /**
     * The readable label of a contract path: validation.attributes of its last segment when
     * translated, otherwise the segment without "_id" and with spaces.
     */
    public static function label(string $path): string
    {
        $field = (string) last(explode('.', $path));

        if (Lang::has('validation.attributes.'.$field)) {
            return (string) __('validation.attributes.'.$field);
        }

        return str_replace('_', ' ', (string) preg_replace('/_id$/', '', $field));
    }

    /**
     * Replaces the path the contract messages show as attribute (underscores as spaces, see
     * ContractValidator) with the label.
     */
    private static function relabel(string $message, string $path): string
    {
        $message = str_replace(str_replace('_', ' ', $path), self::label($path), $message);

        return self::relabelOther($message, $path);
    }

    /**
     * The dependentRequired message also names the field that needs this one (":other", the
     * bare property name with spaces): it gets the label of that sibling property too.
     */
    private static function relabelOther(string $message, string $path): string
    {
        $template = preg_quote((string) __('contract.dependentRequired'), '/');
        $pattern = '/^'.str_replace(
            [preg_quote(':attribute', '/'), preg_quote(':other', '/')],
            ['.+?', '(.+?)'],
            $template,
        ).'$/u';

        if (preg_match($pattern, $message, $match, PREG_OFFSET_CAPTURE) !== 1 || ! isset($match[1])) {
            return $message;
        }

        [$other, $offset] = $match[1];
        $parent = implode('.', array_slice(explode('.', $path), 0, -1));
        $label = self::label(ltrim($parent.'.'.str_replace(' ', '_', $other), '.'));

        return substr_replace($message, $label, $offset, strlen($other));
    }
}
