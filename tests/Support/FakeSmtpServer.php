<?php

namespace Tests\Support;

use RuntimeException;

/** Starts fake-smtp-server.php in its own process; stop() (or the end of the object) ends it. */
class FakeSmtpServer
{
    public readonly int $port;

    private readonly string $log;

    /** @var resource|null */
    private $process;

    private array $pipes = [];

    /** @param  array<string, mixed>  $options  see fake-smtp-server.php */
    public function __construct(array $options = [])
    {
        $this->log = tempnam(sys_get_temp_dir(), 'smtp');
        $this->process = proc_open(
            [PHP_BINARY, '-d', 'display_startup_errors=0', '-d', 'xdebug.mode=off', __DIR__.'/fake-smtp-server.php', '0', $this->log, json_encode($options)],
            [1 => ['pipe', 'w'], 2 => ['file', $this->log.'.err', 'a']],
            $this->pipes,
        );

        $port = 0;
        while (($line = fgets($this->pipes[1])) !== false) {
            if (ctype_digit(trim($line))) {
                $port = (int) $line;
                break;
            }
        }

        if ($port === 0) {
            throw new RuntimeException('The fake mail server did not start: '.@file_get_contents($this->log.'.err'));
        }

        $this->port = $port;
        // The settings accept the usual mail ports only; this one is any free port.
        config()->set('mail_settings.ports', [...config('mail_settings.ports'), $port]);
    }

    /** Everything it was sent, as one text (the password shows here as base64, as on the wire). */
    public function transcript(): string
    {
        return (string) file_get_contents($this->log);
    }

    /** @return list<array{from: string, to: list<string>, user: string|null, data: string}> */
    public function messages(): array
    {
        preg_match_all('/^MESSAGE (.+)$/m', $this->transcript(), $found);

        return array_map(fn ($json) => json_decode($json, true), $found[1]);
    }

    public function stop(): void
    {
        if ($this->process) {
            fclose($this->pipes[1]);
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
            @unlink($this->log);
            @unlink($this->log.'.err');
        }
    }

    public function __destruct()
    {
        $this->stop();
    }
}
