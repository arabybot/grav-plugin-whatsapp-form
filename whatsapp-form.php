<?php

namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Grav\Common\Plugin;
use Grav\Plugin\WhatsappForm\Message;
use RocketTheme\Toolbox\Event\Event;

/**
 * WhatsApp Form Messages: a "whatsapp" process action for the Form plugin.
 */
class WhatsappFormPlugin extends Plugin
{
    /** @return array */
    public static function getSubscribedEvents()
    {
        return ['onFormProcessed' => ['onFormProcessed', 0]];
    }

    /** @return ClassLoader */
    public function autoload()
    {
        $loader = new ClassLoader();
        $loader->addPsr4('Grav\\Plugin\\WhatsappForm\\', __DIR__ . '/classes/');
        $loader->register();

        return $loader;
    }

    /** A message that is not sent is written in the log. The form goes on either way: the visitor did their part. */
    public function onFormProcessed(Event $event)
    {
        if ($event['action'] !== 'whatsapp') {
            return;
        }

        try {
            $values = $event['form']->value();
            $values = is_object($values) && method_exists($values, 'toArray') ? $values->toArray() : (array) $values;
            (new Message($this->grav))->fromForm((array) $event['params'], $values);
        } catch (\Throwable $e) {
            $this->grav['log']->error('whatsapp-form: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }
}
