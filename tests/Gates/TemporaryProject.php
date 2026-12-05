<?php

declare(strict_types=1);

namespace Tests\Gates;

/** Builds a throw-away project tree for a gate to scan, and removes it after the test. */
trait TemporaryProject
{
    private string $project = '';

    /** @param array<string, string> $files relative path => content */
    private function project(array $files, bool $git = false): string
    {
        $this->project = sys_get_temp_dir().'/gate-'.bin2hex(random_bytes(6));
        mkdir($this->project, 0777, true);
        foreach ($files as $path => $content) {
            $full = $this->project.'/'.$path;
            if (! is_dir(dirname($full))) {
                mkdir(dirname($full), 0777, true);
            }
            file_put_contents($full, $content);
        }
        if ($git) {
            exec('git -C '.escapeshellarg($this->project).' init -q && git -C '.escapeshellarg($this->project).' add -A');
        }

        return $this->project;
    }

    protected function tearDown(): void
    {
        if ($this->project !== '' && is_dir($this->project)) {
            exec('rm -rf '.escapeshellarg($this->project));
        }
        parent::tearDown();
    }
}
