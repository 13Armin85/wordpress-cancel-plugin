<?php
namespace Armin\SmartCancel;

defined('ABSPATH') || exit;

abstract class Trigger
{
    public function __construct(protected readonly Runner $runner) {}
    abstract public function register(): void;
}

final class ScheduledTrigger extends Trigger
{
    public function register(): void
    {
        add_action(Schedule::HOOK, [$this, 'handle']);
    }

    public function handle(): void
    {
        if (Schedule::config()['enabled']) {
            $this->runner->run('cron');
        }
    }
}
