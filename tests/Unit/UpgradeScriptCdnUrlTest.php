<?php

/**
 * Runs the CDN resolution at the top of a script against a temporary .env file and returns the resolved CDN.
 */
function resolveCdnWithScript(string $scriptPath, ?string $envFileContents, string $environmentCdnUrl = '', string $channelCdn = 'https://cdn.coollabs.io/coolify'): string
{
    $script = file_get_contents(dirname(__DIR__, 2).'/'.$scriptPath);
    preg_match('/^ENV_FILE="\/data\/coolify\/source\/\.env"\n(.*?^CDN=.*?)\n/ms', $script, $resolution);
    expect($resolution)->not->toBeEmpty();

    $envFile = sys_get_temp_dir().'/coolify-cdn-env-'.bin2hex(random_bytes(4));
    if ($envFileContents !== null) {
        file_put_contents($envFile, $envFileContents);
    }

    $process = proc_open(
        ['bash', '-c', implode("\n", [
            'CDN='.escapeshellarg($channelCdn),
            'CDN_URL='.escapeshellarg($environmentCdnUrl),
            'ENV_FILE='.escapeshellarg($envFile),
            $resolution[1],
            'printf %s "$CDN"',
        ])],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect(proc_close($process))->toBe(0, $errors);
    if (is_file($envFile)) {
        unlink($envFile);
    }

    return $output;
}

$scripts = ['install' => 'scripts/install.sh', 'upgrade' => 'scripts/upgrade.sh'];

it('keeps the official CDN without CDN_URL', function (string $scriptPath) {
    expect(resolveCdnWithScript($scriptPath, null))->toBe('https://cdn.coollabs.io/coolify')
        ->and(resolveCdnWithScript($scriptPath, "APP_ENV=production\n"))->toBe('https://cdn.coollabs.io/coolify');
})->with($scripts);

it('uses CDN_URL from the .env file', function (string $scriptPath) {
    expect(resolveCdnWithScript($scriptPath, "CDN_URL=\"https://mirror.example.com/cdn/\"\n"))
        ->toBe('https://mirror.example.com/cdn/coolify');
})->with($scripts);

it('prefers CDN_URL from the environment', function (string $scriptPath) {
    expect(resolveCdnWithScript($scriptPath, "CDN_URL=https://old.example.com\n", 'https://mirror.example.com'))
        ->toBe('https://mirror.example.com/coolify');
})->with($scripts);

it('keeps the channel path of a preview or nightly script', function (string $scriptPath) {
    expect(resolveCdnWithScript($scriptPath, "CDN_URL=https://mirror.example.com\n", channelCdn: 'https://cdn.coollabs.io/coolify/nightly'))
        ->toBe('https://mirror.example.com/coolify/nightly');
})->with($scripts);

it('keeps the CDN line that sync-cdn.sh rewrites for each channel', function (string $scriptPath) {
    expect(file_get_contents(dirname(__DIR__, 2).'/'.$scriptPath))
        ->toMatch('/^CDN="https:\/\/cdn\.coollabs\.io\/coolify"$/m');
})->with($scripts);

it('pulls the Docker Hub images of the stack through DOCKER_HUB_REGISTRY_URL', function () {
    $compose = file_get_contents(dirname(__DIR__, 2).'/docker-compose.yml');

    expect($compose)
        ->toContain('image: "${DOCKER_HUB_REGISTRY_URL:-docker.io}/library/postgres:15-alpine"')
        ->toContain('image: "${DOCKER_HUB_REGISTRY_URL:-docker.io}/library/redis:7-alpine"');
});
