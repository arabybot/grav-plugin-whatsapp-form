<?php

namespace Grav\Plugin\WhatsappForm;

use Grav\Common\Grav;

/**
 * From a form's settings and what the visitor typed to the messages to send.
 */
class Message
{
    /** @var Grav */
    private $grav;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
    }

    /**
     * @param array $params the action's settings in the form: to, template, language, variables
     * @param array $values what the visitor typed, by field name
     * @return int how many messages were sent
     */
    public function fromForm(array $params, array $values)
    {
        $config = $this->grav['config'];
        $template = trim((string) ($params['template'] ?? $config->get('plugins.whatsapp-form.template')));
        $language = trim((string) ($params['language'] ?? $config->get('plugins.whatsapp-form.language', 'en')));
        $country = (string) $config->get('plugins.whatsapp-form.country_code');
        $variables = [];

        foreach (array_values((array) ($params['variables'] ?? [])) as $variable) {
            $variables[] = Text::line(Text::fill($variable, $values));
        }

        $sender = new Sender($this->grav);
        $limits = new Limits($this->grav);
        $sent = 0;

        foreach ($this->to($params, $values, $country) as list($phone, $typed)) {
            $problem = $limits->refuse($phone, $typed) ?: $sender->send($phone, $template, $language, $variables);

            if ($problem === '') {
                $sent++;
            } else {
                $this->grav['log']->error('whatsapp-form: the message to ' . Text::mask($phone) . ' was not sent. ' . $problem);
            }
        }

        return $sent;
    }

    /**
     * Who gets it. A number typed by a visitor is one number and no more, whatever they write in the field.
     *
     * @return array[] pairs: the number, and whether a visitor typed it
     */
    private function to(array $params, array $values, $country)
    {
        $to = $params['to'] ?? $this->grav['config']->get('plugins.whatsapp-form.to');
        $phones = [];

        foreach (is_array($to) ? $to : explode(',', (string) $to) as $one) {
            $typed = Text::hasField($one);
            $phone = Text::phone(Text::fill($one, $values), $country);

            if ($phone !== '') {
                $phones[$phone] = [$phone, $typed];
            } elseif (!$typed && trim((string) $one) !== '') {
                $this->grav['log']->error('whatsapp-form: "' . Text::line((string) $one) . '" in "to" is not a phone number with its country code.');
            }
        }

        return array_values($phones);
    }
}
