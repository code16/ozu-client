<?php

beforeEach(function () {
    $this->path = base_path('.mcp.json');
    @unlink($this->path);
    config(['ozu-client.api_host' => 'https://ozu.code16.fr/']);
});

afterEach(fn () => @unlink($this->path));

it('creates the .mcp.json file', function () {
    $this->artisan('ozu:mcp')->assertSuccessful();

    expect(json_decode(file_get_contents($this->path), true))->toBe([
        'mcpServers' => ['ozu' => ['type' => 'http', 'url' => 'https://ozu.code16.fr/mcp/ozu']],
    ])->and(file_get_contents($this->path))->toContain('https://ozu.code16.fr/mcp/ozu');
});

it('keeps other servers and keys', function () {
    file_put_contents($this->path, json_encode([
        'foo' => 1,
        'mcpServers' => ['other' => ['command' => 'x'], 'ozu' => ['url' => 'old']],
    ]));

    $this->artisan('ozu:mcp')->assertSuccessful();

    $json = json_decode(file_get_contents($this->path), true);
    expect($json['foo'])->toBe(1)
        ->and($json['mcpServers']['other'])->toBe(['command' => 'x'])
        ->and($json['mcpServers']['ozu']['url'])->toBe('https://ozu.code16.fr/mcp/ozu');
});

it('is idempotent', function () {
    $this->artisan('ozu:mcp')->assertSuccessful();
    $first = file_get_contents($this->path);
    $this->artisan('ozu:mcp')->assertSuccessful();

    expect(file_get_contents($this->path))->toBe($first);
});

it('does not overwrite an invalid json file', function () {
    file_put_contents($this->path, '{nope');

    $this->artisan('ozu:mcp')->assertFailed();

    expect(file_get_contents($this->path))->toBe('{nope');
});

it('uses the configured api host', function () {
    config(['ozu-client.api_host' => 'https://ozu.test']); // no trailing slash

    $this->artisan('ozu:mcp')->assertSuccessful();

    expect(json_decode(file_get_contents($this->path), true)['mcpServers']['ozu']['url'])
        ->toBe('https://ozu.test/mcp/ozu');
});
