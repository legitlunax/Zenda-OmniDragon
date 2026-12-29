<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Single definition writer; the injected obligation policy runs on the owning transaction. */
final class CurrencyDefinitions implements CurrencyDefinitionsInterface
{
    private $database;
    private $assertChange;
    private string $table;

    public function __construct($websiteDatabase, callable $assertChange, string $table = 'ZendaWeb_CREDITS_CONFIG')
    {
        if (!is_object($websiteDatabase) || !method_exists($websiteDatabase, 'query') || !method_exists($websiteDatabase, 'transaction')) throw new \InvalidArgumentException('A transactional website database is required.');
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $table)) throw new \InvalidArgumentException('Invalid currency definition table.');
        $this->database = $websiteDatabase;
        $this->assertChange = $assertChange;
        $this->table = 'dbo.['.$table.']';
    }

    public function create(array $definition): void
    {
        $data = $this->validate($definition);
        $this->write('INSERT INTO '.$this->table.' (config_title,config_database,config_table,config_credits_col,config_user_col,config_user_col_id,config_checkonline,config_display) VALUES (:title,:database,:table,:creditscol,:usercol,:usercolid,:checkonline,:display)', $data);
    }

    public function update(int $id, array $definition): void
    {
        $this->id($id);
        $data = $this->validate($definition);
        $replacement = ['config_database'=>$data['database'], 'config_table'=>$data['table'], 'config_credits_col'=>$data['creditscol'], 'config_user_col'=>$data['usercol'], 'config_user_col_id'=>$data['usercolid']];
        $this->database->transaction(function($database) use ($id, $data, $replacement): void {
            ($this->assertChange)($database, $id, $replacement);
            $this->write('UPDATE '.$this->table.' SET config_title=:title,config_database=:database,config_table=:table,config_credits_col=:creditscol,config_user_col=:usercol,config_user_col_id=:usercolid,config_checkonline=:checkonline,config_display=:display WHERE config_id=:id', ['id'=>$id]+$data, $database);
        });
    }

    public function delete(int $id): void
    {
        $this->id($id);
        $this->database->transaction(function($database) use ($id): void {
            ($this->assertChange)($database, $id, null);
            $this->write('DELETE FROM '.$this->table.' WHERE config_id=?', [$id], $database);
        });
    }

    private function id(int $id): void
    {
        if ($id < 1 || $id > 2147483647) throw new \DomainException('Select a currency configuration.');
    }

    private function validate(array $definition): array
    {
        $title = $definition['config_title'] ?? null;
        if (!is_string($title) || $title === '' || $title === '0' || strlen($title) > 50 || !preg_match('/\A[a-zA-Z0-9 ]+\z/D', $title)) throw new \DomainException('Currency title must contain letters, numbers and spaces, up to 50 bytes.');
        if (!in_array($definition['config_database'] ?? null, ['MuOnline','Me_MuOnline'], true)) throw new \DomainException('Select a supported currency database.');
        if (!in_array($definition['config_user_col_id'] ?? null, ['userid','username','email','character'], true)) throw new \DomainException('Select a supported currency owner identifier.');
        $part = '(?:[A-Za-z_][A-Za-z0-9_]{0,127}|\[[A-Za-z_][A-Za-z0-9_]{0,127}\])';
        foreach (['config_table','config_credits_col','config_user_col'] as $key) {
            $value = $definition[$key] ?? null;
            if (!is_string($value) || !preg_match('/\A'.$part.($key === 'config_table' ? '(?:\.'.$part.')?' : '').'\z/D', $value)) throw new \DomainException('Invalid currency mapping identifier.');
            $definition[$key] = str_replace(['[',']'], '', $value);
        }
        foreach (['config_checkonline'=>1,'config_display'=>0] as $key=>$default) {
            $value = $definition[$key] ?? $default;
            if (!in_array($value, [true,false,0,1,'0','1'], true)) throw new \DomainException('Currency flags must be enabled or disabled.');
            $definition[$key] = (int)(bool)$value;
        }
        return ['title'=>$title, 'database'=>$definition['config_database'], 'table'=>$definition['config_table'], 'creditscol'=>$definition['config_credits_col'], 'usercol'=>$definition['config_user_col'], 'usercolid'=>$definition['config_user_col_id'], 'checkonline'=>$definition['config_checkonline'], 'display'=>$definition['config_display']];
    }

    private function write(string $sql, array $data, $database = null): void
    {
        try {
            if (!(($database ?? $this->database)->query($sql, $data))) throw new \RuntimeException('Currency definition write refused.');
        } catch (\Throwable $error) {
            throw new \RuntimeException('Could not save the currency definition. Please try again.', 0, $error);
        }
    }
}