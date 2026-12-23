<?php

namespace Grav\Plugin\WhatsappForm;

/**
 * What goes into a message. Only {field} is replaced, never Twig: these words come from visitors.
 */
class Text
{
    const FIELD = '/\{([a-z0-9_.\-]+)\}/i';

    /** "New message from {name}" with what was typed in the field called name. */
    public static function fill($text, array $values)
    {
        return is_scalar($text) ? preg_replace_callback(self::FIELD, static function ($found) use ($values) {
            return self::value($values, $found[1]);
        }, (string) $text) : '';
    }

    public static function hasField($text)
    {
        return is_scalar($text) && preg_match(self::FIELD, (string) $text) === 1;
    }

    /** WhatsApp takes no line break and no long gap in a variable, and none may be empty. */
    public static function line($text, $most = 500)
    {
        $text = trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', (string) $text));
        $text = mb_strlen($text) > $most ? rtrim(mb_substr($text, 0, $most - 1)) . '…' : $text;

        return $text === '' ? '-' : $text;
    }

    /** A number as WhatsApp wants it: the country code first, digits only. Empty when it is not one. */
    public static function phone($text, $country = '')
    {
        // Arabic and Persian digits are what many phones type.
        $text = strtr(trim((string) $text), array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789')
        ));

        if (!preg_match('/^\+?[\d\s().\-]+$/', $text)) {
            return '';
        }

        $country = preg_replace('/\D+/', '', (string) $country);
        $digits = preg_replace('/\D+/', '', $text);

        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        } elseif ($country !== '' && $text[0] !== '+' && strpos($digits, '0') === 0) {
            $digits = $country . substr($digits, 1);
        }

        return preg_match('/^[1-9]\d{7,14}$/', $digits) ? $digits : '';
    }

    /** A phone number for the log: enough to find it, not enough to call it. */
    public static function mask($phone)
    {
        return substr($phone, 0, 4) . '…' . substr($phone, -3);
    }

    private static function value(array $values, $name)
    {
        $value = $values;

        foreach (array_key_exists($name, $values) ? [$name] : explode('.', $name) as $step) {
            $value = is_array($value) ? ($value[$step] ?? null) : null;
        }

        // Checkboxes and multiple choices: the chosen ones. With "use: keys" Grav gives {gift: 1, fast: 0} instead of a list.
        if (is_array($value)) {
            $switches = is_string(key($value)) && array_diff(array_map('strval', array_filter($value, 'is_scalar')), ['0', '1', '']) === [];
            $value = $switches ? array_keys(array_filter($value)) : array_filter($value, 'is_scalar');
            $value = implode(', ', $value);
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
