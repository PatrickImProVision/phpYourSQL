<?php

namespace App\Libraries;

use RuntimeException;

class DatabaseConfigWriter
{
    /**
     * @param array<string, mixed> $config
     */
    public function writeDefaultGroup(array $config): void
    {
        $path = APPPATH . 'Config' . DIRECTORY_SEPARATOR . 'Database.php';
        $raw  = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Could not read Config/Database.php.');
        }

        if (! preg_match('/public\s+array\s+\$default\s*=\s*\[(.*?)\];/s', $raw, $m)) {
            throw new RuntimeException('Could not locate $default database config block.');
        }

        $block = $m[1];

        foreach ($config as $key => $value) {
            if ($value === null) {
                continue;
            }
            // Keep complex nested arrays untouched to avoid malformed multi-line replacements.
            if (is_array($value)) {
                continue;
            }
            $replacement = '        \'' . $key . '\'     => ' . $this->exportValue($value) . ',';
            $pattern     = '/^[ \t]*\'' . preg_quote((string) $key, '/') . '\'[ \t]*=>[^\n]*,?\s*$/m';

            if (preg_match($pattern, $block) === 1) {
                $block = preg_replace($pattern, $replacement, $block, 1) ?? $block;
            }
        }

        $updated = preg_replace('/public\s+array\s+\$default\s*=\s*\[(.*?)\];/s', "public array \$default = [\n" . $block . '    ];', $raw, 1);
        if ($updated === null) {
            throw new RuntimeException('Failed to update default block.');
        }

        if (file_put_contents($path, $updated) === false) {
            throw new RuntimeException('Could not write Config/Database.php.');
        }
    }

    /**
     * @param mixed $value
     */
    private function exportValue($value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_array($value)) {
            return str_replace("\n", "\n        ", var_export($value, true));
        }

        return var_export((string) $value, true);
    }
}

