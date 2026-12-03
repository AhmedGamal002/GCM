<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\StringInput;
use Tests\TestCase;

/**
 * Every command the scheduler runs is one its command accepts, exactly as the scheduler writes it. A flag given as
 * `'--flag' => true` is written `--flag='1'`, which the command refuses — and the only sign of it is work that never
 * gets done (the queue of the sustainability reports).
 */
class ScheduledCommandsTest extends TestCase
{
    public function test_every_scheduled_command_is_accepted_as_the_scheduler_writes_it(): void
    {
        $checked = [];

        foreach (app(Schedule::class)->events() as $event) {
            $this->assertMatchesRegularExpression('/artisan["\']? \S/', (string) $event->command);

            $line = preg_replace('/^.*?artisan["\']? /', '', $event->command);
            $name = strtok($line, ' ');
            $command = Artisan::all()[$name] ?? null;
            $this->assertNotNull($command, "{$name} is not a command");

            $command->mergeApplicationDefinition();
            $input = new StringInput($line);
            $input->bind($command->getDefinition()); // throws when an option or a value is not accepted
            $input->validate();

            $checked[] = $name;
        }

        $this->assertContains('queue:work', $checked);
        $this->assertContains('reports:monthly-reminder', $checked);
    }

    public function test_the_queue_worker_of_the_one_cron_stops_when_there_is_nothing_to_do(): void
    {
        $worker = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:work'));

        $this->assertMatchesRegularExpression('/--stop-when-empty(\s|$)/', $worker->command);
        $this->assertSame('* * * * *', $worker->expression);
    }
}
