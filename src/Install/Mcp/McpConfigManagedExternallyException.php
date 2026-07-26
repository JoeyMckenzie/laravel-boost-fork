<?php

declare(strict_types=1);

namespace Laravel\Boost\Install\Mcp;

use RuntimeException;

/**
 * Thrown when an agent's MCP config file is managed externally (e.g. a symlink
 * into a read-only Nix/devenv store) and must not be written by Boost.
 *
 * This signals a deliberate skip, not a failure.
 */
class McpConfigManagedExternallyException extends RuntimeException
{
    //
}
