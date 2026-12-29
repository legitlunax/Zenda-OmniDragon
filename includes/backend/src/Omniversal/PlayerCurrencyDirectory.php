<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Website-owned currency records, without constructing legacy wallet or account services. */
final class PlayerCurrencyDirectory implements PlayerCurrencyDirectoryInterface
{
    private $database;
    private string $configurationTable;
    private string $historyTable;

    public function __construct($websiteDb, string $configurationTable = 'ZendaWeb_CREDITS_CONFIG', string $historyTable = 'ZendaWeb_CREDITS_LOGS')
    {
        if (!is_object($websiteDb) || !method_exists($websiteDb, 'fetchAllOrFail')) throw new \InvalidArgumentException('A strict website database reader is required.');
        foreach ([$configurationTable, $historyTable] as $table) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $table)) throw new \InvalidArgumentException('Invalid currency directory table identifier.');
        }
        $this->database = $websiteDb;
        $this->configurationTable = 'dbo.['.$configurationTable.']';
        $this->historyTable = 'dbo.['.$historyTable.']';
    }

    public function configurations(): array
    {
        return $this->rows('SELECT * FROM '.$this->configurationTable.' ORDER BY [config_id] ASC');
    }

    public function recentTransactions(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 50) throw new \DomainException('Select a transaction history limit from 1 to 50.');
        // SQL Server TOP is interpolated only after validating a typed bounded integer.
        return $this->rows('SELECT TOP '.$limit.' * FROM '.$this->historyTable.' ORDER BY [log_id] DESC');
    }

    private function rows(string $sql): array
    {
        try {
            $rows = $this->database->fetchAllOrFail($sql, []);
            if (!is_array($rows)) throw new \RuntimeException('Invalid currency directory result.');
            foreach ($rows as $row) if (!is_array($row)) throw new \RuntimeException('Invalid currency directory row.');
            return $rows;
        } catch (\Throwable $error) {
            throw new \RuntimeException('Currency directory is unavailable. Please try again.', 0, $error);
        }
    }
}