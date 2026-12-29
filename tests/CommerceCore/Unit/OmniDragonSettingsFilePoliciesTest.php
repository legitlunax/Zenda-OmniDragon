<?php
declare(strict_types=1);
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Omniversal\EmailSettings;
use WebEngine\Backend\Omniversal\RankingSettings;
use WebEngine\Backend\Support\Logger;

return static function (callable $check, callable $throws): void {
    $root=sys_get_temp_dir().'/omni-settings-policies-'.bin2hex(random_bytes(8));
    mkdir($root,0700);
    try {
        $config=new Repository($root); $logger=new Logger($root.'/audit.jsonl');
        $rankingPath=$root.'/rankings.xml';
        file_put_contents($rankingPath,'<settings><active>1</active><default_ranking>levels</default_ranking><extension mode="custom"><value>keep</value></extension></settings>');
        $ranking=new RankingSettings($config,$logger,$rankingPath);
        $snapshot=$ranking->snapshot();
        file_put_contents($rankingPath,"\n",FILE_APPEND);
        $changed=file_get_contents($rankingPath);
        $throws(static function () use ($ranking,$snapshot): void { $ranking->replace(false,'',$snapshot['revision'],'Owner'); },'Rankings detect raw-byte edits even when the settings values did not change.',DomainException::class);
        $check(file_get_contents($rankingPath)===$changed,'A stale ranking update preserves the exact externally edited file.');
        $fresh=$ranking->snapshot();
        $ranking->replace(false,'',$fresh['revision'],'Owner');
        $xml=simplexml_load_file($rankingPath);
        $check((string)$xml->extension['mode']==='custom' && (string)$xml->extension->value==='keep','Ranking writes preserve custom nested nodes and attributes.');

        $emailPath=$root.'/email.xml';
        file_put_contents($emailPath,'<settings><active>0</active><smtp_pass>SYNTHETIC_INITIAL_PASSWORD</smtp_pass><email_templates><template custom="yes">keep</template></email_templates></settings>');
        if (DIRECTORY_SEPARATOR!=='\\') { chmod($emailPath,0640); chmod($rankingPath,0640); }
        $email=new EmailSettings($config,$logger,$emailPath);
        $first=$email->snapshot();
        file_put_contents($emailPath,"\n",FILE_APPEND);
        $check($email->snapshot()['revision']===$first['revision'],'Email revisions describe known values rather than XML formatting.');
        $save=static function (?string $password,bool $clear,string $revision) use ($email): array {
            return $email->replace(false,'','',false,'smtp.invalid',587,'fixture',$password,$clear,$revision,'Owner');
        };
        $current=$save(null,false,$first['revision']);
        $check((string)simplexml_load_file($emailPath)->smtp_pass==='SYNTHETIC_INITIAL_PASSWORD','Null password input keeps the stored password.');
        $current=$save('',false,$current['revision']);
        $check((string)simplexml_load_file($emailPath)->smtp_pass==='SYNTHETIC_INITIAL_PASSWORD','Blank password input keeps the stored password.');
        $newPassword='SYNTHETIC_REPLACEMENT<&"';
        $current=$save($newPassword,false,$current['revision']);
        $xml=simplexml_load_file($emailPath);
        $check((string)$xml->smtp_pass===$newPassword,'Replacement password round-trips XML special characters.');
        $check((string)$xml->email_templates->template['custom']==='yes' && (string)$xml->email_templates->template==='keep','Email writes preserve custom template nodes and attributes.');
        $check(!array_key_exists('smtp_pass',$current) && $current['smtp_pass_configured'],'Email projection exposes password presence only.');
        $before=file_get_contents($emailPath);
        $throws(static function () use ($save,$first): void { $save(null,false,$first['revision']); },'Stale known-value revisions reject email updates.',DomainException::class);
        $check(file_get_contents($emailPath)===$before,'Stale email updates cannot alter the file or stored password.');
        $current=$save('SYNTHETIC_IGNORED_PASSWORD',true,$current['revision']);
        $check((string)simplexml_load_file($emailPath)->smtp_pass==='' && !$current['smtp_pass_configured'],'Explicit clear takes precedence over a replacement value.');
        $audit=file_get_contents($root.'/audit.jsonl');
        foreach (['SYNTHETIC_INITIAL_PASSWORD','SYNTHETIC_REPLACEMENT','SYNTHETIC_IGNORED_PASSWORD'] as $secret) $check(strpos($audit,$secret)===false,'Audit never contains a synthetic password.');
        if (DIRECTORY_SEPARATOR!=='\\') {
            clearstatcache();
            $check((fileperms($emailPath)&0777)===0640,'Email updates preserve the existing file permissions.');
        }
        // Audit remains a separate save-then-log step: failure does not undo persisted XML.
        file_put_contents($root.'/blocked-log-parent','file');
        $badLogger=new Logger($root.'/blocked-log-parent/audit.jsonl');
        $failingRanking=new RankingSettings($config,$badLogger,$rankingPath);
        $revision=$failingRanking->snapshot()['revision'];
        $throws(static function () use ($failingRanking,$revision): void { $failingRanking->replace(true,'levels',$revision,'Owner'); },'Audit failure is reported after saving (unit runner converts the filesystem warning).',ErrorException::class);
        $check($failingRanking->snapshot()['active'] && $failingRanking->snapshot()['default_ranking']==='levels','Audit failure does not falsely imply that the saved configuration rolled back.');
        $probe=fopen($rankingPath.'.lock','c');
        try { $check(flock($probe,LOCK_EX|LOCK_NB),'Audit failure releases the settings lock.'); }
        finally { flock($probe,LOCK_UN); fclose($probe); }
        if (DIRECTORY_SEPARATOR!=='\\') { clearstatcache(); $check((fileperms($rankingPath)&0777)===0640,'Ranking updates preserve the existing file permissions.'); }
    } finally {
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
        rmdir($root);
    }
};
