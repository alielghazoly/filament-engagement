<?php

namespace Uniparticle\FilamentEngagement\Ai;

/**
 * First line of defence for model-written SQL: one plain SELECT using known functions.
 * The real boundary is the database user, which can only read the analytics table.
 */
class SqlGuard
{
    private const FORBIDDEN_WORDS = [
        'insert', 'update', 'delete', 'merge', 'drop', 'alter', 'create', 'truncate', 'grant', 'revoke', 'copy',
        'call', 'execute', 'prepare', 'deallocate', 'listen', 'notify', 'vacuum', 'analyze', 'lock', 'set',
        'reset', 'into', 'explain', 'refresh', 'reindex', 'cluster', 'begin', 'commit', 'rollback',
    ];

    private const ALLOWED_BEFORE_PARENTHESIS = [
        // syntax
        'all', 'and', 'any', 'array', 'as', 'between', 'by', 'case', 'cast', 'distinct', 'else', 'except', 'exists',
        'filter', 'from', 'group', 'having', 'ilike', 'in', 'intersect', 'is', 'join', 'lateral', 'like', 'limit',
        'materialized', 'not', 'offset', 'on', 'or', 'over', 'select', 'some', 'then', 'union', 'using', 'values',
        'when', 'where', 'with', 'within', 'rollup', 'cube', 'sets',
        // types
        'char', 'decimal', 'numeric', 'timestamp', 'varchar',
        // aggregates and window functions
        'array_agg', 'avg', 'bool_and', 'bool_or', 'corr', 'count', 'cume_dist', 'dense_rank', 'first_value', 'lag',
        'last_value', 'lead', 'max', 'min', 'mode', 'nth_value', 'ntile', 'percent_rank', 'percentile_cont',
        'percentile_disc', 'rank', 'row_number', 'stddev', 'string_agg', 'sum', 'variance',
        // scalar
        'abs', 'age', 'array_length', 'cardinality', 'ceil', 'ceiling', 'coalesce', 'concat', 'concat_ws', 'date',
        'date_bin', 'date_part', 'date_trunc', 'exp', 'extract', 'floor', 'format', 'generate_series', 'greatest',
        'initcap', 'least', 'left', 'length', 'ln', 'log', 'lower', 'lpad', 'ltrim', 'make_date', 'make_interval',
        'mod', 'now', 'nullif', 'position', 'power', 'replace', 'right', 'round', 'rtrim', 'sign', 'split_part',
        'sqrt', 'starts_with', 'strpos', 'substr', 'substring', 'to_char', 'to_date', 'to_timestamp', 'trim', 'trunc',
        'unnest', 'upper', 'width_bucket',
    ];

    /** @return string the statement without its trailing semicolon */
    public function check(string $sql): string
    {
        $sql = rtrim(trim($sql), "; \t\r\n");

        if ($sql === '' || strlen($sql) > 8000) {
            throw new UnsafeQuery('The query is empty or too long.');
        }

        $code = $this->codeOnly($sql);

        if (str_contains($code, ';')) {
            throw new UnsafeQuery('Only one statement is allowed.');
        }

        if (! preg_match('/^[\s(]*(select|with)\b/', $code)) {
            throw new UnsafeQuery('Only SELECT queries are allowed.');
        }

        foreach (['$', '\\', '?'] as $character) {
            if (str_contains($code, $character)) {
                throw new UnsafeQuery("The character {$character} is not allowed outside string values.");
            }
        }

        if (str_contains($code, '--') || str_contains($code, '/*')) {
            throw new UnsafeQuery('SQL comments are not allowed.');
        }

        if (preg_match('/\b(' . implode('|', self::FORBIDDEN_WORDS) . ')\b/', $code, $match)) {
            throw new UnsafeQuery("The keyword {$match[1]} is not allowed.");
        }

        if (preg_match('/\b(pg_\w*|information_schema)\b/', $code, $match)) {
            throw new UnsafeQuery("Access to {$match[1]} is not allowed.");
        }

        // every "word (" must be a known keyword, type or function
        preg_match_all('/([a-z_][a-z0-9_]*)\s*\(/', $code, $calls);

        foreach (array_unique($calls[1]) as $name) {
            if (! in_array($name, self::ALLOWED_BEFORE_PARENTHESIS, true)) {
                throw new UnsafeQuery("The function {$name} is not allowed. For a CTE, do not list its column names.");
            }
        }

        return $sql;
    }

    /**
     * Lower-cased SQL with the contents of string values blanked and quoted identifiers
     * unquoted, so that keyword and function checks cannot be dodged by quoting.
     */
    private function codeOnly(string $sql): string
    {
        $code = '';
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $character = $sql[$i];

            if ($character !== "'" && $character !== '"') {
                $code .= $character;

                continue;
            }

            // E'..' changes escaping rules and U&"..." hides names: neither is needed
            if (preg_match('/(?:(?<![a-z0-9_])e|u&)$/i', substr($sql, max(0, $i - 2), min(2, $i)))) {
                throw new UnsafeQuery('Escaped string and identifier syntax is not allowed.');
            }

            $content = '';
            for ($i++; ; $i++) {
                if ($i >= $length) {
                    throw new UnsafeQuery('The query has an unterminated quote.');
                }

                if ($sql[$i] === $character) {
                    if (($sql[$i + 1] ?? '') !== $character) {
                        break;
                    }
                    $i++; // doubled quote
                }

                $content .= $sql[$i];
            }

            if ($character === "'") {
                $code .= "''";
            } elseif (preg_match('/^[A-Za-z0-9_ ]*$/', $content)) {
                $code .= ' ' . $content . ' ';
            } else {
                throw new UnsafeQuery('Quoted identifiers may only contain letters, numbers, spaces and underscores.');
            }
        }

        return strtolower($code);
    }
}
