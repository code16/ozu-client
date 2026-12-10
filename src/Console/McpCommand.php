<?php

namespace Code16\OzuClient\Console;

use Illuminate\Console\Command;

class McpCommand extends Command
{
    protected $signature = 'ozu:mcp';
    protected $description = 'Adds the Ozu MCP server to the .mcp.json file of the project.';

    public function handle(): int
    {
        $path = base_path('.mcp.json');
        $config = [];

        if (file_exists($path)) {
            $config = json_decode(file_get_contents($path), true);

            if (!is_array($config)) {
                $this->error('The existing .mcp.json is not valid JSON, please fix it first (file left untouched).');

                return self::FAILURE;
            }
        }

        $config['mcpServers']['ozu'] = [
            'type' => 'http',
            'url' => rtrim(config('ozu-client.api_host'), '/').'/mcp/ozu',
        ];

        file_put_contents($path, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info('Ozu MCP server configured in .mcp.json. Restart your MCP client and log in to Ozu when prompted.');

        if ($key = config('ozu-client.website_key')) {
            $this->line("Use the website key \"$key\" with the Ozu tools.");
        }

        return self::SUCCESS;
    }
}
