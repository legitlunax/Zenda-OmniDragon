<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Diagnostics;

/**
 * Serial allocator candidate classifier.
 *
 * This helper inspects procedure definition SQL (e.g. dbo.WZ_GetItemSerial) and
 * reports whether the text looks like an atomic increment. That is a reading
 * of the procedure body, not a proof: the text can be read without the native
 * GameServer callers that share the same table, and a heuristic cannot show
 * that the allocator is safe under concurrent native writers.
 *
 * Authorization therefore never comes from this class. Only an exact reviewed
 * deployment contract in Resources/serial-allocators.php can enable serial
 * allocation, and the diagnostic service matches it by the SHA256 of the exact
 * procedure definition. The former registry writer was removed with that
 * decision: nothing here may create, extend or persist an approval, because a
 * generated contract would silently re-grant the trust this class cannot
 * establish.
 */
final class SerialAutoContract
{
    /**
     * Inspect procedure definition SQL and report whether it looks like an atomic
     * serial increment allocator (such as standard dbo.WZ_GetItemSerial).
     *
     * The result is a candidate signal for operator review. It never
     * authorizes serial allocation.
     */
    public static function isConcurrencySafe(string $definition, string $resultColumn = 'ItemSerial'): bool
    {
        $clean = preg_replace('/\/\*.*?\*\//s', ' ', $definition);
        $clean = preg_replace('/--.*?[\r\n]/', ' ', (string)$clean);
        $clean = trim((string)preg_replace('/\s+/', ' ', (string)$clean));
        if ($clean === '') {
            return false;
        }

        // Must update a serial column or increment a value
        // Standard atomic update: UPDATE ... SET @var = col = col + 1 or SET col = col + 1
        $hasAtomicUpdate = (bool)preg_match('/UPDATE\s+(?:\[?\w+\]?\.)?\[?\w+\]?\s+SET\s+.*?(\+\s*1|\+\s*@)/i', $clean);
        $hasUpdate = (bool)preg_match('/\bUPDATE\b/i', $clean);

        // Reject unguarded read-then-write: SELECT @var = col FROM table; UPDATE table SET col = @var + 1
        // without UPDLOCK/HOLDLOCK/TABLOCKX or BEGIN TRAN
        $hasUnguardedSelectBeforeUpdate = false;
        if (preg_match('/SELECT\s+@\w+\s*=\s*\[?\w+\]?\s+FROM\s+(?:\[?\w+\]?\.)?\[?\w+\]?(.*?)(?:;|\bUPDATE\b)/i', $clean, $m)) {
            $between = $m[1] ?? '';
            if (!preg_match('/WITH\s*\(\s*(?:UPDLOCK|HOLDLOCK|TABLOCKX|ROWLOCK)/i', $between) && !preg_match('/BEGIN\s+TRAN/i', $clean)) {
                $hasUnguardedSelectBeforeUpdate = true;
            }
        }
        if ($hasUnguardedSelectBeforeUpdate) {
            return false;
        }

        // Must select or output the serial column or variable
        $colPattern = preg_quote($resultColumn, '/');
        $hasResult = (bool)preg_match('/SELECT\s+.*?(' . $colPattern . '|ItemSerial|@\w+)/i', $clean)
            || (bool)preg_match('/OUTPUT\s+INSERTED\./i', $clean);

        return $hasUpdate && ($hasAtomicUpdate || preg_match('/BEGIN\s+TRAN/i', $clean)) && $hasResult;
    }

    /**
     * Build a candidate contract for operator review.
     *
     * The returned array is not an approval. It carries the exact procedure
     * fingerprint an operator has to compare against the native deployment
     * before registering it in the reviewed source registry.
     */
    public static function createContract(
        string $definition,
        string $profile,
        int $bits,
        string $resultColumn,
        string $procedure = 'dbo.WZ_GetItemSerial'
    ): array {
        $hash = hash('sha256', $definition);
        return [
            'hash' => $hash,
            'contract' => [
                'profile'       => $profile !== '' ? $profile : '*',
                'bits'          => in_array($bits, [32, 64], true) ? $bits : 32,
                'result_column' => $resultColumn !== '' ? $resultColumn : 'ItemSerial',
                'procedure'     => $procedure,
                'candidate'     => true,
                'review_required' => true,
            ],
        ];
    }
}

