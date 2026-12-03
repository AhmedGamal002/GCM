<?php

/*
 * A pretend mail server on 127.0.0.1 for the e-mail settings tests: plain PHP, no framework, one process.
 *
 *   php fake-smtp-server.php <port, 0 = any free one> <log file> <JSON options>
 *
 * Prints the port it listens on. Every line it is sent, and one `MESSAGE` line (JSON) per e-mail it takes, goes to the
 * log file. Options: user, pass (when set a login is asked for), silent (says nothing at all, like a port that expects
 * SSL), and any of greeting / auth / mail / rcpt / data / end = the answer to give at that step instead of the usual.
 */

[, $port, $log, $json] = $argv + [1 => '0', 2 => 'php://stderr', 3 => '{}'];
$options = json_decode($json, true) ?: [];

$server = stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $error);
if (! $server) {
    fwrite(STDERR, $error);
    exit(1);
}

echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";
flush();

$write = fn (string $line) => file_put_contents($log, $line."\n", FILE_APPEND);
$clients = [];
$until = time() + (int) ($options['seconds'] ?? 60);

while (time() < $until) {
    $read = [$server, ...array_map(fn ($c) => $c['socket'], $clients)];
    $none = null;

    if (! @stream_select($read, $none, $none, 1)) {
        continue;
    }

    foreach ($read as $socket) {
        if ($socket === $server) {
            $new = stream_socket_accept($server, 1);
            if ($new) {
                $clients[(int) $new] = ['socket' => $new, 'step' => 'command', 'from' => '', 'to' => [], 'data' => '', 'user' => '', 'in' => false];
                $write('CONNECT');
                if (empty($options['silent'])) {
                    fwrite($new, ($options['greeting'] ?? '220 fake ready')."\r\n");
                }
            }

            continue;
        }

        $id = (int) $socket;
        $client = &$clients[$id];
        $line = fgets($socket);

        if ($line === false) {
            fclose($socket);
            unset($client, $clients[$id]);

            continue;
        }

        $line = rtrim($line, "\r\n");
        $say = fn (string $answer) => fwrite($socket, $answer."\r\n");

        if ($client['step'] === 'data') {
            if ($line !== '.') {
                $client['data'] .= $line."\n";
            } else {
                $client['step'] = 'command';
                $write('MESSAGE '.json_encode(['from' => $client['from'], 'to' => $client['to'], 'user' => $client['in'] ? $client['user'] : null, 'data' => $client['data']]));
                $say($options['end'] ?? '250 Ok: queued as 1');
            }
            unset($client);

            continue;
        }

        $write($line);

        if ($client['step'] === 'user') {
            $client['user'] = base64_decode($line);
            $client['step'] = 'pass';
            $say('334 UGFzc3dvcmQ6');
        } elseif ($client['step'] === 'pass') {
            $client['step'] = 'command';
            $right = $client['user'] === ($options['user'] ?? null) && base64_decode($line) === ($options['pass'] ?? null);
            $client['in'] = $right && ! isset($options['auth']);
            $say($client['in'] ? '235 Authenticated' : ($options['auth'] ?? '535 5.7.8 Authentication failed'));
        } elseif (stripos($line, 'EHLO') === 0) {
            $say('250-fake');
            $say(isset($options['user']) ? '250 AUTH LOGIN' : '250 HELP');
        } elseif (stripos($line, 'AUTH LOGIN') === 0) {
            $client['step'] = 'user';
            $say('334 VXNlcm5hbWU6');
        } elseif (stripos($line, 'MAIL FROM:') === 0) {
            $client['from'] = trim(substr($line, 10), '<> ');
            $client['to'] = [];
            $client['data'] = '';
            $say(isset($options['user']) && ! $client['in'] ? '530 5.7.0 Authentication required' : ($options['mail'] ?? '250 Ok'));
        } elseif (stripos($line, 'RCPT TO:') === 0) {
            $client['to'][] = trim(substr($line, 8), '<> ');
            $say($options['rcpt'] ?? '250 Ok');
        } elseif (strcasecmp($line, 'DATA') === 0) {
            if (isset($options['data'])) {
                $say($options['data']);
            } else {
                $client['step'] = 'data';
                $say('354 Go ahead');
            }
        } elseif (strcasecmp($line, 'QUIT') === 0) {
            $say('221 Bye');
            fclose($socket);
            unset($client, $clients[$id]);

            continue;
        } else {
            $say('250 Ok');
        }

        unset($client);
    }
}
