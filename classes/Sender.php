<?php

namespace Grav\Plugin\WhatsappForm;

use Grav\Common\Grav;
use Grav\Common\HTTP\Client;

/**
 * Sends one template message, straight to Meta's Cloud API or through ArabyBot.
 */
class Sender
{
    const META = 'https://graph.facebook.com/v27.0';
    const ARABYBOT = 'https://app.arabybot.com/api/v1';
    const TIMEOUT = 8;

    /** @var Grav */
    private $grav;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
    }

    /** @return string nothing when it was accepted, or the reason it was not */
    public function send($phone, $template, $language, array $variables)
    {
        $through = $this->setting('provider', 'meta') === 'arabybot' ? 'arabybot' : 'meta';
        $token = trim((string) (getenv('WHATSAPP_FORM_TOKEN') ?: $this->setting('token')));

        if ($token === '') {
            return 'There is no access token in the plugin\'s settings.';
        }

        if ($template === '') {
            return 'There is no template name, in the form or in the plugin\'s settings.';
        }

        if ($through === 'meta') {
            $from = preg_replace('/\D+/', '', (string) $this->setting('phone_number_id'));

            if ($from === '') {
                return 'There is no phone number ID in the plugin\'s settings.';
            }

            $address = self::META . '/' . $from . '/messages';
            $body = ['messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'template', 'template' => ['name' => $template, 'language' => ['code' => $language]]];

            if ($variables !== []) {
                $body['template']['components'] = [['type' => 'body', 'parameters' => array_map(static function ($text) {
                    return ['type' => 'text', 'text' => $text];
                }, $variables)]];
            }
        } else {
            $address = self::ARABYBOT . '/messages/template';
            $body = ['to' => $phone, 'template' => $template, 'language' => $language, 'variables' => $variables];
        }

        // Another address is only for tests.
        $test = getenv('WHATSAPP_FORM_API');
        $address = $test ? str_replace([self::META, self::ARABYBOT], rtrim($test, '/'), $address) : $address;

        try {
            $answer = Client::getClient(['timeout' => self::TIMEOUT, 'max_duration' => self::TIMEOUT, 'max_redirects' => 0])
                ->request('POST', $address, ['headers' => ['Authorization' => 'Bearer ' . $token], 'json' => $body]);
            $status = $answer->getStatusCode();
            $said = json_decode($answer->getContent(false), true);
        } catch (\Throwable $e) {
            return ($through === 'meta' ? 'Meta' : 'ArabyBot') . ' could not be reached.';
        }

        if ($status >= 200 && $status < 300) {
            return '';
        }

        $said = is_array($said) ? $said : [];
        $error = is_array($said['error'] ?? null) ? $said['error'] : [];
        $reason = $through === 'meta' ? ($error['message'] ?? '') : ($said['message_en'] ?? $said['message'] ?? $said['error_code'] ?? '');
        $reason = is_scalar($reason) ? (string) $reason : '';
        // Meta repeats the token in some errors.
        $reason = str_replace($token, '…', $reason);

        return trim(($through === 'meta' ? 'Meta' : 'ArabyBot') . ' answered HTTP ' . $status . '. ' . ($reason === '' ? '' : Text::line($reason, 300)));
    }

    private function setting($name, $else = '')
    {
        return $this->grav['config']->get('plugins.whatsapp-form.' . $name, $else);
    }
}
