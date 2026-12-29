<?php
/** Filesystem-owned credentials and revocable installer sessions. */
final class SetupAccess
{
    private $path;
    private $licenseHash;
    private $root;
    private $fileOwnership;
    const OWNERSHIP_FILENAME = 'setup-ownership.txt';
    /** The commercial hash comes only from the encrypted, verified license gate. */
    public function __construct($root, $licenseHash = null, $fileOwnership = false)
    {
        if ($licenseHash !== null && (!is_string($licenseHash) || !preg_match('/^[a-f0-9]{64}$/D', $licenseHash))) throw new InvalidArgumentException('Invalid verified setup license context.');
        $this->root = rtrim($root, '/\\');
        $this->path = $this->root.'/includes/config/setup-access.json'; $this->licenseHash = $licenseHash;
        $this->fileOwnership = $fileOwnership === true;
    }
    public function usesLicense() { return $this->licenseHash !== null; }
    public function enableOwnership()
    {
        if (!$this->fileOwnership) throw new RuntimeException('File ownership mode is required.');
        $this->locked(function () {
            $marker = $this->root.'/includes/config/setup-file-access.disabled';
            if (file_exists($marker) && !@unlink($marker)) throw new RuntimeException('Cannot remove the setup disable marker.');
            if (is_file($this->path) && !@unlink($this->path)) throw new RuntimeException('Cannot revoke previous setup sessions.');
        });
    }
    public function ownershipChallenge()
    {
        return array('token'=>bin2hex(random_bytes(32)), 'expires'=>time()+900);
    }
    public function validOwnershipChallenge($challenge)
    {
        return is_array($challenge) && is_string($challenge['token'] ?? null)
            && preg_match('/\A[a-f0-9]{64}\z/D', $challenge['token'])
            && is_int($challenge['expires'] ?? null) && $challenge['expires'] > time()
            && $challenge['expires'] <= time()+900;
    }
    public function ownershipDocument($challenge)
    {
        if (!$this->fileOwnership || !$this->validOwnershipChallenge($challenge)) throw new RuntimeException('The ownership challenge expired. Reload setup and download a new file.');
        return $challenge['token']."\n";
    }
    /** Read only a fixed private local path: never a URL, browser upload, or client pathname. */
    public function verifyOwnership($challenge)
    {
        $expected = $this->ownershipDocument($challenge);
        return $this->locked(function () use ($challenge, $expected) {
            if (!$this->validOwnershipChallenge($challenge)) throw new RuntimeException('The ownership challenge expired. Download a new file.');
            if (file_exists($this->root.'/includes/config/setup-file-access.disabled')) throw new RuntimeException('File-based setup has been disabled by the server owner.');
            $raw = is_file($this->path) ? json_decode((string)file_get_contents($this->path), true) : null;
            if (!empty($raw['disabled'])) throw new RuntimeException('Setup has been disabled by the server owner.');
            $path = $this->root.'/includes/config/'.self::OWNERSHIP_FILENAME;
            clearstatcache(true, $path);
            $directory = realpath($this->root.'/includes/config');
            if (is_link($this->root.'/includes') || is_link($this->root.'/includes/config') || is_link($path)
                || !$directory || !is_file($path) || realpath(dirname($path)) !== $directory) throw new RuntimeException('Upload the downloaded setup-ownership.txt to includes/config/ on this webserver, then verify again.');
            $document = @file_get_contents($path, false, null, 0, 66);
            if (!is_string($document) || !hash_equals($expected, $document)) throw new RuntimeException('The ownership file does not match this browser session. Upload its latest downloaded file, without changing the contents.');
            $hash = hash('sha256', $challenge['token']);
            $state = $this->state();
            if ($state && hash_equals($state['hash'], $hash)) throw new RuntimeException('This ownership challenge was already used. Reload setup for a new file.');
            // Consume the local proof before granting access. Fail closed if removal is denied.
            if (!@unlink($path)) throw new RuntimeException('Cannot remove the ownership proof. Check server file permissions and try again.');
            $state = array('credential'=>'ownership', 'license_context'=>$this->licenseHash, 'hash'=>$hash, 'expires'=>0,
                'generation'=>bin2hex(random_bytes(16)), 'attempts'=>0, 'blocked_until'=>0, 'disabled'=>false);
            $this->write($state);
            return array('hash'=>$hash, 'expires'=>0, 'generation'=>$state['generation'], 'last_seen'=>time());
        });
    }
    private function licenseState()
    {
        return array('credential'=>'license', 'hash'=>$this->licenseHash, 'expires'=>0, 'generation'=>bin2hex(random_bytes(16)), 'attempts'=>0, 'blocked_until'=>0, 'disabled'=>false);
    }
    public function enableLicense()
    {
        if (!$this->usesLicense()) throw new RuntimeException('A verified commercial license is required.');
        $this->locked(function () { $this->write($this->licenseState()); });
    }
    private function locked(callable $work)
    {
        $lock = @fopen($this->path.'.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock the private setup access file.');
        try { return $work(); } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
    public function state()
    {
        if (!is_file($this->path)) return null;
        $state = json_decode((string)@file_get_contents($this->path), true);
        if (!is_array($state) || !is_string($state['hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $state['hash']) || !is_int($state['expires'] ?? null) || $state['expires'] < 0) return null;
        if (isset($state['generation']) && (!is_string($state['generation']) || !preg_match('/^[a-f0-9]{32}$/D', $state['generation']))) return null;
        if ($state['expires'] === 0 && !isset($state['generation'])) return null;
        if ($this->fileOwnership) {
            if (($state['credential'] ?? null) !== 'ownership' || ($state['license_context'] ?? null) !== $this->licenseHash || $state['expires'] !== 0) return null;
        } elseif ($this->usesLicense()) {
            if (($state['credential'] ?? null) !== 'license' || $state['expires'] !== 0 || !is_bool($state['disabled'] ?? null) || !hash_equals($this->licenseHash, $state['hash'])) return null;
        } elseif (isset($state['credential'])) return null;
        return $state;
    }
    private function write(array $state)
    {
        $temp = $this->path.'.'.bin2hex(random_bytes(8)).'.tmp';
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($temp, $json, LOCK_EX) !== strlen($json)) { @unlink($temp); throw new RuntimeException('Cannot write private setup access file.'); }
        @chmod($temp, 0600);
        if (!@rename($temp, $this->path)) { @unlink($temp); throw new RuntimeException('Cannot replace private setup access file.'); }
    }
    public function enable($minutes = 60)
    {
        if (!is_int($minutes) || $minutes < 5 || $minutes > 120) throw new InvalidArgumentException('Expiry must be 5 to 120 minutes.');
        return $this->issue($minutes);
    }
    public function enablePermanent() { return $this->issue(0); }
    private function issue($minutes)
    {
        if ($this->fileOwnership) throw new RuntimeException('Web setup requires a new filesystem ownership challenge.');
        if ($this->usesLicense()) throw new RuntimeException('Commercial setup uses the existing license file.');
        return $this->locked(function () use ($minutes) {
            $token = bin2hex(random_bytes(32));
            $expires = $minutes === 0 ? 0 : time()+60*$minutes;
            $this->write(array('hash'=>hash('sha256', $token), 'expires'=>$expires, 'generation'=>bin2hex(random_bytes(16)), 'attempts'=>0, 'blocked_until'=>0));
            return $token;
        });
    }
    public function disable($expectedHash = null)
    {
        return $this->locked(function () use ($expectedHash) {
            $state = $this->state();
            if ($expectedHash !== null && (!$state || !hash_equals($state['hash'], $expectedHash))) throw new RuntimeException('The setup key changed. Unlock setup again.');
            if ($this->fileOwnership) {
                $marker = $this->root.'/includes/config/setup-file-access.disabled';
                if (@file_put_contents($marker, "Disabled by server owner.\n", LOCK_EX) === false) throw new RuntimeException('Cannot disable file-based setup.');
                @chmod($marker, 0600);
                if ($state) { $state['generation'] = bin2hex(random_bytes(16)); $this->write($state); }
                return;
            }
            if ($this->usesLicense()) { $state = $this->licenseState(); $state['disabled'] = true; $this->write($state); }
            elseif (is_file($this->path) && !@unlink($this->path)) throw new RuntimeException('Cannot close setup. Check the private setup file permissions and try again.');
        });
    }
    public function unlock($token)
    {
        if ($this->fileOwnership) throw new RuntimeException('Verify the downloaded ownership file on the webserver instead of entering a setup key.');
        return $this->locked(function () use ($token) {
            $state = $this->state();
            if ($this->usesLicense() && !$state) $state = $this->licenseState();
            if ($this->usesLicense() && $state['disabled']) throw new RuntimeException('Commercial setup has been disabled by the server owner.');
            if (!$state || ($state['expires'] !== 0 && $state['expires'] <= time())) throw new RuntimeException('Setup is locked or the access key expired. A current access key is required.');
            if (($state['blocked_until'] ?? 0) > time()) throw new RuntimeException('Too many attempts. Wait five minutes before trying again.');
            $valid = is_string($token) && ($this->usesLicense() ? strlen($token)>0 && strlen($token)<=16384 : (bool)preg_match('/^[a-f0-9]{64}$/D', $token)) && hash_equals($state['hash'], hash('sha256', $token));
            if (!$valid) {
                $state['attempts'] = ($state['attempts'] ?? 0)+1;
                if ($state['attempts'] >= 10) { $state['blocked_until'] = time()+300; $state['attempts'] = 0; }
                $this->write($state);
                throw new RuntimeException($this->usesLicense() ? 'Use the matching license.lic file supplied for this website.' : 'Invalid setup key.');
            }
            $state['attempts'] = 0; $state['blocked_until'] = 0; $this->write($state);
            return array('hash'=>$state['hash'], 'expires'=>$state['expires'], 'generation'=>$state['generation'] ?? null, 'last_seen'=>time());
        });
    }
    public function authorized($grant)
    {
        if ($this->fileOwnership && file_exists($this->root.'/includes/config/setup-file-access.disabled')) return false;
        $state = $this->state();
        if ($state && !empty($state['disabled'])) return false;
        if (!is_array($grant) || !$state || !is_int($grant['expires'] ?? null) || $grant['expires'] !== $state['expires']) return false;
        if ($state['expires'] !== 0 && $state['expires'] <= time()) return false;
        if (isset($state['generation']) && (!is_string($grant['generation'] ?? null) || !hash_equals($state['generation'], $grant['generation']))) return false;
        return is_int($grant['last_seen'] ?? null) && $grant['last_seen'] > time()-1800
            && is_string($grant['hash'] ?? null) && hash_equals($state['hash'], $grant['hash']);
    }
    /** Lock all browser sessions, retaining a permanent key for future recovery. */
    public function close(array $grant)
    {
        return $this->locked(function () use ($grant) {
            if (!$this->authorized($grant)) throw new RuntimeException('Setup authorization changed or expired. Unlock it again.');
            $this->closeState($grant['hash']);
        });
    }
    private function closeState($expectedHash)
    {
        $state = $this->state();
        if (!$state || !is_string($expectedHash) || !hash_equals($state['hash'], $expectedHash)) throw new RuntimeException('The setup key changed. Unlock setup again.');
        if ($state['expires'] === 0) { $state['generation'] = bin2hex(random_bytes(16)); $this->write($state); }
        elseif (!@unlink($this->path)) throw new RuntimeException('Cannot close setup. Check the private setup file permissions and try again.');
    }
    /** Hold authorization stable while SQL/config writes run; CLI rotation waits for this operation. */
    public function beginOperation(array $grant)
    {
        $lock = @fopen($this->path.'.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another setup operation is running. Wait for it to finish and retry.');
        if (!$this->authorized($grant)) { flock($lock, LOCK_UN); fclose($lock); throw new RuntimeException('Setup authorization expired. Unlock it again.'); }
        return $lock;
    }
    public function consumeOperation($lock, $expectedHash)
    {
        if (!is_resource($lock)) throw new RuntimeException('Setup operation authorization is unavailable.');
        $this->closeState($expectedHash);
    }
}
