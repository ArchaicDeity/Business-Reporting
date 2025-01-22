<?php

declare(strict_types=1);

function verify(bool $condition, string $rule): void
{
    if (!$condition) {
        throw new RuntimeException($rule);
    }
}

function withReportingServer(string $path, callable $checks, string $query = ''): void
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    verify($socket !== false, 'Could not allocate a test port.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    $root = dirname(__DIR__);
    $log = dirname($path) . '/http-server.log';
    $server = proc_open(
        [PHP_BINARY, '-d', 'session.save_path=' . dirname($path), '-d', 'upload_max_filesize=2M', '-d', 'post_max_size=3M', '-d', 'max_file_uploads=1', '-S', $address, '-t', $root . '/public'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root,
        ['REPORTING_DATABASE' => $path],
    );
    verify(is_resource($server), 'Could not launch the PHP test server.');
    fclose($pipes[0]);

    try {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $probe = @stream_socket_client('tcp://' . $address, timeout: 0.1);
            if ($probe !== false) {
                fclose($probe);
                $checks('http://' . $address . '/' . $query);
                return;
            }
            usleep(20_000);
        }
        throw new RuntimeException('PHP test server did not start.');
    } catch (Throwable $error) {
        fwrite(STDERR, (string) file_get_contents($log));
        throw $error;
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
}

function request(string $url, string $method = 'GET', array $session = [], ?string $feed = null, ?string $csv = null, ?string $review = null): array
{
    $headers = "Connection: close\r\n";
    $options = ['method' => $method, 'timeout' => 5, 'ignore_errors' => true];
    if (isset($session['cookie'])) {
        $headers .= 'Cookie: ' . $session['cookie'] . "\r\n";
    }
    if ($method === 'POST') {
        $csrf = $session['csrf'] ?? '';
        if ($review !== null) {
            $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $options['content'] = http_build_query(['action' => 'confirm', 'csrf' => $csrf, 'review' => $review]);
        } else {
            $boundary = 'preview-http-test-boundary';
            $headers .= "Content-Type: multipart/form-data; boundary=$boundary\r\n";
            $options['content'] = "--$boundary\r\nContent-Disposition: form-data; name=\"csrf\"\r\n\r\n$csrf\r\n"
                . "--$boundary\r\nContent-Disposition: form-data; name=\"feed\"\r\n\r\n$feed\r\n"
                . "--$boundary\r\nContent-Disposition: form-data; name=\"csv\"; filename=\"demo.csv\"\r\n"
                . "Content-Type: text/csv\r\n\r\n$csv\r\n--$boundary--\r\n";
        }
    }
    $options['header'] = $headers;
    $response = file_get_contents($url, false, stream_context_create(['http' => $options]));
    verify(is_string($response), 'HTTP request did not return a response.');
    return [implode("\n", $http_response_header), $response];
}

function sessionFor(string $url): array
{
    [$headers, $body] = request($url);
    verify(preg_match('/set-cookie:\s*(reporting_preview=[^;\r\n]+)/i', $headers, $cookie) === 1, 'Missing session cookie');
    verify(preg_match('/name="csrf" value="([a-f0-9]{64})"/', $body, $csrf) === 1, 'Missing CSRF token');
    verify(str_contains(strtolower($headers), 'samesite=strict') && str_contains(strtolower($headers), 'httponly'), 'Session flags missing');
    return ['cookie' => $cookie[1], 'csrf' => $csrf[1]];
}

function responseHas(array $response, int $status, string ...$fragments): void
{
    [$headers, $body] = $response;
    verify(str_contains($headers, ' ' . $status . ' '), 'Unexpected HTTP status: ' . $headers);
    verify(str_contains(strtolower($headers), 'cache-control: no-store'), 'Preview response must not be cacheable.');
    foreach ($fragments as $fragment) {
        verify(str_contains($body, $fragment), 'Expected preview to show ' . $fragment . '.');
    }
}
