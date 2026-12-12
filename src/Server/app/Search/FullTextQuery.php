<?php

namespace App\Search;

/**
 * Turns what a person types into a MySQL BOOLEAN MODE query that behaves like PostgreSQL's
 * websearch_to_tsquery, which RedGraniteCms used:
 *
 *   coffee shop        both words required          +coffee +shop
 *   "coffee shop"      the phrase is required       +"coffee shop"
 *   coffee -decaf      decaf excluded               +coffee -decaf
 *   tea or coffee      either word                  +(tea coffee)
 *
 * Characters that are operators in boolean mode are removed from words, so input cannot inject
 * operators of its own.
 */
final class FullTextQuery
{
    public static function toBoolean(string $text): string
    {
        preg_match_all('/(-?)"([^"]*)"?|(\S+)/u', $text, $matches, PREG_SET_ORDER);

        /** @var array<int, array{kind:string, text:string}> $tokens */
        $tokens = [];
        foreach ($matches as $m) {
            if (isset($m[3]) && $m[3] !== '') {
                $raw = $m[3];
                if (strcasecmp($raw, 'or') === 0) {
                    $tokens[] = ['kind' => 'or', 'text' => ''];

                    continue;
                }
                $negated = str_starts_with($raw, '-');
                foreach (self::words($raw) as $word) {
                    $tokens[] = ['kind' => $negated ? 'not' : 'word', 'text' => $word];
                }
            } else {
                $words = self::words($m[2]);
                if ($words !== []) {
                    $tokens[] = ['kind' => $m[1] === '-' ? 'not' : 'word', 'text' => '"'.implode(' ', $words).'"'];
                }
            }
        }

        // Group words joined by "or"; every other word is required.
        $clauses = [];
        $pendingOr = false;
        foreach ($tokens as $token) {
            if ($token['kind'] === 'or') {
                $pendingOr = $clauses !== [] && end($clauses)['kind'] !== 'not';

                continue;
            }
            if ($token['kind'] === 'not') {
                $clauses[] = ['kind' => 'not', 'parts' => [$token['text']]];
                $pendingOr = false;

                continue;
            }
            if ($pendingOr) {
                $clauses[array_key_last($clauses)]['parts'][] = $token['text'];
                $pendingOr = false;

                continue;
            }
            $clauses[] = ['kind' => 'and', 'parts' => [$token['text']]];
        }

        $out = [];
        foreach ($clauses as $clause) {
            if ($clause['kind'] === 'not') {
                $out[] = '-'.$clause['parts'][0];
            } elseif (count($clause['parts']) === 1) {
                $out[] = '+'.$clause['parts'][0];
            } else {
                $out[] = '+('.implode(' ', $clause['parts']).')';
            }
        }

        // A query of exclusions alone matches nothing in MySQL, as in PostgreSQL.
        return implode(' ', $out);
    }

    /** @return string[] */
    private static function words(string $raw): array
    {
        $clean = preg_replace('/[+\-><()~*"@]+/u', ' ', $raw) ?? '';

        return preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
