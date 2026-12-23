<?php

namespace Grav\Plugin\WhatsappForm;

use Grav\Common\Grav;

/**
 * A form is open to anyone, and every message costs money: a ceiling for each hour, and for each number a visitor types.
 */
class Limits
{
    const HOUR = 3600;
    const DAY = 86400;

    /** @var Grav */
    private $grav;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
    }

    /** @return string why this message may not go, or nothing; it counts when it may */
    public function refuse($phone, $typed)
    {
        $config = $this->grav['config'];
        $hour = (int) $config->get('plugins.whatsapp-form.most_per_hour', 60);
        $number = (int) $config->get('plugins.whatsapp-form.most_per_number', 3);
        $folder = $this->grav['locator']->findResource('user-data://', true, true) . '/whatsapp-form';

        if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) {
            return 'The folder ' . basename($folder) . ' cannot be made in user/data, so messages cannot be counted.';
        }

        $file = fopen($folder . '/sent.json', 'c+');

        if (!$file || !flock($file, LOCK_EX)) {
            return 'user/data/whatsapp-form/sent.json cannot be written, so messages cannot be counted.';
        }

        $now = time();
        // Numbers are kept as fingerprints, for a day.
        $who = substr(hash_hmac('sha256', $phone, (string) $config->get('security.salt')), 0, 16);
        $sent = array_filter((array) json_decode((string) stream_get_contents($file), true), static function ($one) use ($now) {
            return is_array($one) && ($one[0] ?? 0) > $now - self::DAY;
        });
        $reason = '';

        if ($hour > 0 && count(array_filter($sent, static function ($one) use ($now) {
            return $one[0] > $now - self::HOUR;
        })) >= $hour) {
            $reason = 'The limit of ' . $hour . ' messages an hour is reached (most_per_hour).';
        } elseif ($typed && $number > 0 && count(array_filter($sent, static function ($one) use ($who) {
            return ($one[1] ?? '') === $who;
        })) >= $number) {
            $reason = 'This number already got ' . $number . ' messages today (most_per_number).';
        } else {
            $sent[] = [$now, $who];
        }

        ftruncate($file, 0);
        rewind($file);
        fwrite($file, json_encode(array_values($sent)));
        flock($file, LOCK_UN);
        fclose($file);

        return $reason;
    }
}
