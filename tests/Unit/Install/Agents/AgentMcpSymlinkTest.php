<?php

declare(strict_types=1);

namespace Tests\Unit\Install\Agents;

use Laravel\Boost\Contracts\SupportsMcp;
use Laravel\Boost\Install\Agents\Agent;
use Laravel\Boost\Install\Detection\DetectionStrategyFactory;
use Laravel\Boost\Install\Enums\Platform;
use Laravel\Boost\Install\Mcp\McpConfigManagedExternallyException;
use Mockery;

/**
 * Concrete agent whose MCP config path can be pointed at a real (temp) file so
 * that the native is_link()/is_writable() symlink guard can be exercised.
 */
class McpSymlinkTestAgent extends Agent implements SupportsMcp
{
    public string $configPath = '';

    public function name(): string
    {
        return 'mcp-symlink-test';
    }

    public function displayName(): string
    {
        return 'MCP Symlink Test';
    }

    public function systemDetectionConfig(Platform $platform): array
    {
        return [];
    }

    public function projectDetectionConfig(): array
    {
        return [];
    }

    public function mcpConfigPath(): string
    {
        return $this->configPath;
    }
}

beforeEach(function (): void {
    $this->tmpDir = sys_get_temp_dir().'/boost-mcp-symlink-'.uniqid();
    mkdir($this->tmpDir);

    $this->agent = new McpSymlinkTestAgent(Mockery::mock(DetectionStrategyFactory::class));
});

afterEach(function (): void {
    // Restore permissions so the temp files can be removed, then clean up.
    foreach (glob($this->tmpDir.'/*') ?: [] as $file) {
        @chmod($file, 0644);
        @unlink($file);
    }

    @rmdir($this->tmpDir);
});

test('MCP install is skipped when config is a symlink to an unwritable target', function (): void {
    $target = $this->tmpDir.'/target.json';
    $link = $this->tmpDir.'/link.json';

    $original = json_encode(['mcpServers' => ['managed' => ['command' => 'nix']]], JSON_PRETTY_PRINT);
    file_put_contents($target, $original);
    chmod($target, 0444);
    symlink($target, $link);

    // Running as root ignores permission bits, so the guard can't trigger; skip there.
    if (is_writable($link)) {
        $this->markTestSkipped('Requires a non-root user for read-only permissions to apply.');
    }

    $this->agent->configPath = $link;

    expect(fn (): bool => $this->agent->installMcp('laravel-boost', 'php', ['artisan', 'boost:mcp']))
        ->toThrow(McpConfigManagedExternallyException::class);

    // The symlink and its target are left untouched.
    expect(is_link($link))->toBeTrue()
        ->and(readlink($link))->toBe($target)
        ->and(file_get_contents($target))->toBe($original);
});

test('MCP install writes through a symlink to a writable target', function (): void {
    $target = $this->tmpDir.'/target.json';
    $link = $this->tmpDir.'/link.json';

    file_put_contents($target, '{}');
    symlink($target, $link);

    $this->agent->configPath = $link;

    $result = $this->agent->installMcp('laravel-boost', 'php', ['artisan', 'boost:mcp']);

    expect($result)->toBeTrue()
        ->and(is_link($link))->toBeTrue()
        ->and(file_get_contents($target))
        ->json()
        ->toMatchArray([
            'mcpServers' => [
                'laravel-boost' => [
                    'command' => 'php',
                    'args' => ['artisan', 'boost:mcp'],
                ],
            ],
        ]);
});

test('MCP install writes a normal (non-symlink) config file as before', function (): void {
    $path = $this->tmpDir.'/mcp.json';
    $this->agent->configPath = $path;

    $result = $this->agent->installMcp('laravel-boost', 'php', ['artisan', 'boost:mcp']);

    expect($result)->toBeTrue()
        ->and(is_link($path))->toBeFalse()
        ->and(file_get_contents($path))
        ->json()
        ->toMatchArray([
            'mcpServers' => [
                'laravel-boost' => [
                    'command' => 'php',
                    'args' => ['artisan', 'boost:mcp'],
                ],
            ],
        ]);
});
