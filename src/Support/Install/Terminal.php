<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Install;

/**
 * Whether stdin is a terminal a person can answer prompts on. Symfony keeps the input interactive
 * without -n even when stdin is /dev/null or a pipe (CI, composer scripts, docker RUN), and Prompts
 * then answers every prompt with its default: swisseph:install asks only on a real TTY.
 *
 * @internal Bound in the container so tests can stand in for a terminal; not package API.
 */
class Terminal
{
    public function stdinIsTty(): bool
    {
        return defined('STDIN') && stream_isatty(STDIN);
    }
}
