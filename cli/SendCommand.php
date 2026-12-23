<?php

namespace Grav\Plugin\Console;

use Grav\Common\Grav;
use Grav\Console\ConsoleCommand;
use Grav\Plugin\WhatsappForm\Sender;
use Grav\Plugin\WhatsappForm\Text;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * bin/plugin whatsapp-form send +201001234567 --var="Nour" --var="Do you deliver on Friday?"
 */
class SendCommand extends ConsoleCommand
{
    protected function configure(): void
    {
        $this->setName('send')
            ->setDescription('Sends one real message, to try your settings')
            ->addArgument('to', InputArgument::REQUIRED, 'The number, with its country code')
            ->addOption('template', null, InputOption::VALUE_REQUIRED, 'The template (default: the one in the settings)')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Its language (default: the one in the settings)')
            ->addOption('var', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A variable of the template, in order');
    }

    protected function serve(): int
    {
        $this->initializePlugins();
        $io = $this->getIO();
        $grav = Grav::instance();
        $config = $grav['config'];
        $phone = Text::phone($this->input->getArgument('to'), $config->get('plugins.whatsapp-form.country_code'));

        if ($phone === '') {
            $io->error('Write the number with its country code, like +201001234567.');

            return 2;
        }

        $problem = (new Sender($grav))->send(
            $phone,
            trim((string) ($this->input->getOption('template') ?: $config->get('plugins.whatsapp-form.template'))),
            trim((string) ($this->input->getOption('language') ?: $config->get('plugins.whatsapp-form.language', 'en'))),
            array_map([Text::class, 'line'], $this->input->getOption('var'))
        );

        if ($problem !== '') {
            $io->error($problem);

            return 1;
        }

        $io->success('Accepted. It arrives on ' . $phone . ' in a moment.');

        return 0;
    }
}
