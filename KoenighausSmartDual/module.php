<?php

require_once __DIR__ . '/Tuya35.php';
require_once __DIR__ . '/FrostPolicy.php';
require_once __DIR__ . '/CommandQueue.php';

class KoenighausSmartDual extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('MAC', '');
        $this->RegisterPropertyString('InitialIP', '');
        $this->RegisterPropertyString('DeviceID', '');
        $this->RegisterPropertyString('LocalKey', '');
        $this->RegisterPropertyInteger('Interval', 30);
        $this->RegisterPropertyBoolean('EnableControl', false);
        $this->RegisterPropertyBoolean('DiscoverDHCP', true);
        $this->RegisterAttributeString('CurrentIP', '');
        $this->RegisterAttributeString('DPs', '{}');
        $this->RegisterAttributeString('LastError', '');
        $this->RegisterAttributeInteger('LastSuccess', 0);
        $this->RegisterAttributeInteger('Failures', 0);
        $this->RegisterAttributeInteger('ScanCursor', 1);
        $this->RegisterAttributeInteger('NextScan', 0);
        $this->RegisterAttributeString('Identity', '');
        $this->RegisterAttributeBoolean('FrostOwned', false);
        $this->RegisterAttributeInteger('FrostOwnedSetpoint', 0);
        $this->RegisterTimer('Poll', 0, 'KSD_Poll($_IPS["TARGET"]);');
        $this->RegisterTimer('Commands', 0, 'KSD_ProcessQueue($_IPS["TARGET"]);');
        $this->ConfigureProfiles();
        $this->RegisterVariableBoolean('Power', 'Heizung', '~Switch', 10);
        $this->RegisterVariableInteger('Setpoint', 'Solltemperatur', 'KSD.Setpoint', 20);
        $this->RegisterVariableInteger('Temperature', 'Isttemperatur', 'KSD.Temperature', 30);
        $this->RegisterVariableBoolean('Online', 'Online', '', 40);
        $this->RegisterVariableBoolean('FrostMode', 'Frostschutz', 'KSD.FrostMode', 50);
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $lock = 'KSD_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 20000)) {
            throw new RuntimeException('Konfiguration: laufende Kommunikation bitte abwarten.');
        }
        try {
        $this->ResetQueue();
        $this->SetTimerInterval('Poll', 0);
        $this->SetValue('Online', false);
        $this->ConfigureProfiles();
        $this->RegisterVariableInteger('Setpoint', 'Solltemperatur', 'KSD.Setpoint', 20);
        $this->RegisterVariableInteger('Temperature', 'Isttemperatur', 'KSD.Temperature', 30);
        $this->DisableAction('Power');
        $this->DisableAction('Setpoint');
        $this->RegisterVariableBoolean('FrostMode', 'Frostschutz', 'KSD.FrostMode', 50);
        $this->EnableAction('FrostMode');
        try {
            $this->ValidateConfig();
            $identity = $this->MAC() . '|' . $this->ReadPropertyString('DeviceID');
            if ($identity !== $this->ReadAttributeString('Identity')) {
                $this->WriteAttributeString('Identity', $identity);
                $this->WriteAttributeString('CurrentIP', '');
                $this->WriteAttributeString('DPs', '{}');
                $this->WriteAttributeInteger('LastSuccess', 0);
                $this->WriteAttributeInteger('Failures', 0);
                $this->SetValue('FrostMode', false);
                $this->ReleaseFrostOwnership();
            }
            $this->WriteAttributeInteger('ScanCursor', 1);
            $this->WriteAttributeInteger('NextScan', 0);
            $this->WriteAttributeString('LastError', 'Warte auf erste Statusabfrage');
            if (!$this->ReadPropertyBoolean('EnableControl')) {
                $this->SetValue('FrostMode', false);
                $this->ReleaseFrostOwnership();
            }
            $this->UpdateManualActions();
            $this->SetStatus(102);
            $this->SetTimerInterval('Poll', 1000);
        } catch (Throwable $e) {
            $this->WriteAttributeString('LastError', $e->getMessage());
            $this->SetStatus(104);
        }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        $this->PublishTile();
    }

    private function ConfigureProfiles(): void
    {
        if (!IPS_VariableProfileExists('KSD.FrostMode')) {
            IPS_CreateVariableProfile('KSD.FrostMode', 0);
        }
        IPS_SetVariableProfileAssociation('KSD.FrostMode', 0, 'AUS', '', -1);
        IPS_SetVariableProfileAssociation('KSD.FrostMode', 1, 'AUTOMATIK', '', -1);
        foreach (['KSD.Setpoint' => [5, 30, 1], 'KSD.Temperature' => [-30, 80, 1]] as $name => $range) {
            if (!IPS_VariableProfileExists($name)) {
                IPS_CreateVariableProfile($name, 1);
            }
            IPS_SetVariableProfileValues($name, $range[0], $range[1], $range[2]);
            IPS_SetVariableProfileText($name, '', ' °C');
        }
    }

    private function UpdateManualActions(): void
    {
        if ($this->ReadPropertyBoolean('EnableControl')) {
            $this->EnableAction('Power');
            $this->EnableAction('Setpoint');
        } else {
            $this->DisableAction('Power');
            $this->DisableAction('Setpoint');
        }
    }

    private function MAC(): string
    {
        return strtolower(trim($this->ReadPropertyString('MAC')));
    }

    private function ValidateConfig(): void
    {
        if (!preg_match('/^(?:[0-9a-f]{2}:){5}[0-9a-f]{2}$/D', $this->MAC())) {
            throw new RuntimeException('MAC-Adresse fehlt oder ist ungueltig.');
        }
        $ip = trim($this->ReadPropertyString('InitialIP'));
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !preg_match('/^(10\.|192\.168\.|172\.(?:1[6-9]|2[0-9]|3[01])\.)/', $ip)) {
            throw new RuntimeException('Lokale IPv4-Adresse erforderlich.');
        }
        if (trim($this->ReadPropertyString('DeviceID')) === '') {
            throw new RuntimeException('Tuya-Geraete-ID fehlt.');
        }
        if (strlen($this->ReadPropertyString('LocalKey')) !== 16) {
            throw new RuntimeException('Local Key muss 16 Bytes lang sein.');
        }
    }

    private function ARP(): array
    {
        $entries = [];
        foreach (@file('/proc/net/arp') ?: [] as $line) {
            $p = preg_split('/\s+/', trim($line));
            if (count($p) >= 6 && filter_var($p[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (hexdec($p[2]) & 2)) {
                $entries[$p[0]] = strtolower($p[3]);
            }
        }
        return $entries;
    }

    private function SubnetPrefix(): string
    {
        $ip = $this->ReadPropertyString('InitialIP');
        return substr($ip, 0, strrpos($ip, '.') + 1);
    }

    private function Candidates(): array
    {
        $arp = $this->ARP();
        $prefix = $this->SubnetPrefix();
        $matches = array_keys($arp, $this->MAC(), true);
        $candidates = array_merge([$this->ReadAttributeString('CurrentIP')], $matches, [$this->ReadPropertyString('InitialIP')]);
        return array_values(array_unique(array_filter($candidates, function ($ip) use ($arp, $prefix) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && str_starts_with($ip, $prefix) && (!isset($arp[$ip]) || $arp[$ip] === $this->MAC());
        })));
    }

    private function ScanBatch(): void
    {
        if (!$this->ReadPropertyBoolean('DiscoverDHCP') || time() < $this->ReadAttributeInteger('NextScan') || !function_exists('IPS_Ping')) {
            return;
        }
        // Bounded ARP refresh on the configured /24 only, after failed status reads.
        $prefix = $this->SubnetPrefix();
        $cursor = max(1, $this->ReadAttributeInteger('ScanCursor'));
        $deadline = microtime(true) + 1.5;
        for ($i = 0; $i < 16 && $cursor <= 254 && microtime(true) < $deadline; $i++, $cursor++) {
            $ip = $prefix . $cursor;
            @IPS_Ping($ip, 70);
            if (($this->ARP()[$ip] ?? '') === $this->MAC()) {
                $this->WriteAttributeString('CurrentIP', $ip);
                $cursor = 1;
                $this->WriteAttributeInteger('NextScan', time() + 10);
                break;
            }
        }
        if ($cursor > 254) {
            $cursor = 1;
            $this->WriteAttributeInteger('NextScan', time() + 120);
        }
        $this->WriteAttributeInteger('ScanCursor', $cursor);
    }

    private function OpenSession(string $ip, ?float $deadline = null): KSDTuya35
    {
        $arp = $this->ARP();
        if (isset($arp[$ip]) && $arp[$ip] !== $this->MAC()) {
            throw new RuntimeException('MAC-Konflikt an ' . $ip);
        }
        return new KSDTuya35($ip, $this->ReadPropertyString('LocalKey'), function () use ($ip) {
            return ($this->ARP()[$ip] ?? '') === $this->MAC();
        }, $deadline);
    }

    private function ValidateDPs(array $dps): void
    {
        if (!isset($dps[1], $dps[2], $dps[3]) || !is_bool($dps[1]) || !is_int($dps[2]) || !is_int($dps[3])) {
            throw new RuntimeException('Keine gueltigen Hauptdatenpunkte.');
        }
    }

    private function ReadDevice(): array
    {
        $lastError = 'Keine passende IP im ARP-Cache.';
        $deadline = microtime(true) + 6.0;
        foreach (array_slice($this->Candidates(), 0, 3) as $ip) {
            $session = null;
            try {
                if (microtime(true) >= $deadline) break;
                $session = $this->OpenSession($ip, $deadline);
                $dps = $session->Query();
                $this->ValidateDPs($dps);
                $this->WriteAttributeString('CurrentIP', $ip);
                return $dps;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            } finally {
                if ($session !== null) $session->Close();
            }
        }
        throw new RuntimeException($lastError);
    }

    private function Record(array $dps): void
    {
        $first = $this->ReadAttributeInteger('LastSuccess') === 0;
        foreach (['Power' => 1, 'Setpoint' => 2, 'Temperature' => 3] as $ident => $dp) {
            if ($first || $this->GetValue($ident) !== $dps[$dp]) $this->SetValue($ident, $dps[$dp]);
        }
        if (!$this->GetValue('Online')) $this->SetValue('Online', true);
        $this->WriteAttributeString('DPs', json_encode($dps, JSON_THROW_ON_ERROR));
        $this->WriteAttributeInteger('LastSuccess', time());
        $this->WriteAttributeInteger('Failures', 0);
        $this->WriteAttributeInteger('ScanCursor', 1);
        $this->WriteAttributeString('LastError', '');
    }

    private function RecordError(Throwable $e): void
    {
        if ($this->GetValue('Online')) $this->SetValue('Online', false);
        $this->WriteAttributeInteger('Failures', $this->ReadAttributeInteger('Failures') + 1);
        $key = $this->ReadPropertyString('LocalKey');
        $message = $e->getMessage();
        $this->WriteAttributeString('LastError', $key === '' ? $message : str_replace($key, '[REDACTED]', $message));
    }

    public function Poll(): void
    {
        $lock = 'KSD_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 50)) return;
        try {
            $this->ValidateConfig();
            if ($this->HasQueuedCommands() && $this->GetTimerInterval('Commands')===0) {
                $queueLock=$this->QueueLock();
                if (IPS_SemaphoreEnter($queueLock, 0)) {
                    try { $this->SaveQueue($this->QueueState()); } finally { IPS_SemaphoreLeave($queueLock); }
                }
            }
            try {
                $dps = $this->ReadDevice();
                $this->Record($dps);
                if ($this->ReadPropertyBoolean('EnableControl') && $this->GetValue('FrostMode') && !$this->HasQueuedCommands()) {
                    $this->ApplyFrost($dps);
                }
            } catch (Throwable $e) {
                $this->RecordError($e);
                try { $this->ScanBatch(); } catch (Throwable $ignored) { /* polling must continue */ }
            }
            $seconds = max(15, min(600, $this->ReadPropertyInteger('Interval')));
            if (!$this->GetValue('Online')) $seconds = min(15, $seconds);
            $this->SetTimerInterval('Poll', $seconds * 1000);
        } catch (Throwable $e) {
            $this->RecordError($e);
            $this->SetTimerInterval('Poll', 15000);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        $this->PublishTile();
    }

    private function ReleaseFrostOwnership(): void
    {
        $this->WriteAttributeBoolean('FrostOwned', false);
        $this->WriteAttributeInteger('FrostOwnedSetpoint', 0);
    }

    // Same semaphore as Poll and RequestAction; frost may write only DP 1.
    private function FrostWrite(array $before, bool $target): ?array
    {
        if ($before[1] === $target) return $before;
        if (!$this->ReadPropertyBoolean('EnableControl') || !$this->GetValue('FrostMode')) {
            throw new RuntimeException('Frostschutz nicht freigegeben.');
        }
        $session = $this->OpenSession($this->ReadAttributeString('CurrentIP'));
        try {
            if ($this->HasQueuedCommands() || !$this->ReadPropertyBoolean('EnableControl') || !$this->GetValue('FrostMode')) return null;
            $this->SetBuffer('LastPowerAttempt', (string)microtime(true));
            $session->WriteDP(1, $target);
        } finally {
            $session->Close();
        }
        IPS_Sleep(300);
        $after = $this->ReadDevice();
        $this->Record($after);
        if ($after[1] !== $target) {
            throw new RuntimeException('Frostschutz: Schaltbefehl nicht bestaetigt.');
        }
        return $after;
    }

    private function ApplyFrost(array $dps): void
    {
        $plan = KSD_FrostPolicy::Plan(
            $dps[3], $dps[1], $dps[2],
            $this->ReadAttributeBoolean('FrostOwned'),
            $this->ReadAttributeInteger('FrostOwnedSetpoint')
        );
        if (!$plan['owned'] && $this->ReadAttributeBoolean('FrostOwned')) $this->ReleaseFrostOwnership();

        if ($plan['command'] !== 'none' &&
            ($this->HasQueuedCommands() || microtime(true) - $this->LastPowerAttempt() < KSD_CommandQueue::POWER_GAP)) return;

        if ($plan['command'] === 'start') {
            // Only confirmed automatic OFF -> ON grants ownership.
            // If confirmation is lost, never assume that an ON state is ours.
            $after = $this->FrostWrite($dps, true);
            if ($after !== null && $after[2] === $dps[2]) {
                $this->WriteAttributeInteger('FrostOwnedSetpoint', $after[2]);
                $this->WriteAttributeBoolean('FrostOwned', true);
            }
        } elseif ($plan['command'] === 'stop') {
            if ($this->FrostWrite($dps, false) !== null) $this->ReleaseFrostOwnership();
        }
    }

    private function QueueLock(): string
    {
        return 'KSD_QUEUE_' . $this->InstanceID;
    }

    private function QueueState(): array
    {
        $q = json_decode($this->GetBuffer('Commands'), true);
        return is_array($q) && isset($q['pending'],$q['results'],$q['seq']) ? $q : KSD_CommandQueue::EmptyState();
    }

    // Only the short mailbox lock is held for these operations; never network I/O.
    private function SaveQueue(array $q): void
    {
        $this->SetBuffer('Commands', json_encode($q, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $interval = ($q['pending'] || $q['active'] !== null) ? 250 : 0;
        if ($this->GetTimerInterval('Commands') !== $interval) $this->SetTimerInterval('Commands', $interval);
    }

    private function ResetQueue(): void
    {
        $lock = $this->QueueLock();
        if (!IPS_SemaphoreEnter($lock, 500)) throw new RuntimeException('Befehlsspeicher besetzt.');
        try {
            $this->SaveQueue(KSD_CommandQueue::EmptyState());
            $this->SetBuffer('LastPowerAttempt','0');
        } finally { IPS_SemaphoreLeave($lock); }
    }

    private function HasQueuedCommands(): bool
    {
        $q = $this->QueueState();
        return count($q['pending']) > 0 || $q['active'] !== null;
    }

    private function LastPowerAttempt(): float
    {
        return (float)$this->GetBuffer('LastPowerAttempt');
    }

    private function SetFrostMode(bool $enabled): void
    {
        // Called with device semaphore held, no additional locking.
        if ($enabled) {
            $this->ValidateConfig();
            if (!$this->ReadPropertyBoolean('EnableControl')) throw new RuntimeException('Schreibzugriffe nicht freigegeben.');
        }
        if ((bool)$this->GetValue('FrostMode') !== $enabled) {
            $this->ReleaseFrostOwnership();
            $this->SetValue('FrostMode', $enabled);
        }
        $this->UpdateManualActions();
        if ($enabled) $this->SetTimerInterval('Poll', 1000);
    }

    public function RequestAction($Ident, $Value)
    {
        if ($Ident === 'Refresh') { $this->SetTimerInterval('Poll', 1000); return; }
        $token = bin2hex(random_bytes(12));
        if ($Ident === 'QueueCommand') {
            if (!is_string($Value) || strlen($Value)>256) throw new InvalidArgumentException('Ungueltiger Befehl.');
            $command = json_decode($Value, true);
            if (!is_array($command) || !isset($command['ident'],$command['token']) ||
                !array_key_exists('value',$command) || !is_string($command['ident']) || !is_string($command['token'])) {
                throw new InvalidArgumentException('Ungueltiger Befehl.');
            }
            $Ident=$command['ident']; $Value=$command['value']; $token=$command['token'];
        }
        if (!$this->ReadPropertyBoolean('EnableControl') && !($Ident==='FrostMode' && $Value===false)) {
            throw new RuntimeException('Schreibzugriffe nicht freigegeben.');
        }
        if ($Ident!=='FrostMode' && !$this->GetValue('Online')) throw new RuntimeException('Heizung offline.');
        $lock=$this->QueueLock();
        if (!IPS_SemaphoreEnter($lock,100)) throw new RuntimeException('Befehlsspeicher besetzt; bitte erneut bedienen.');
        try {
            $q=KSD_CommandQueue::Put($this->QueueState(),$Ident,$Value,$token,microtime(true));
            $this->SaveQueue($q);
        } finally { IPS_SemaphoreLeave($lock); }
        $this->PublishTile();
    }

    public function ProcessQueue(): void
    {
        $deviceLock='KSD_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($deviceLock, 0)) return; // worker will try again, no lost intent
        $queueLock=$this->QueueLock();
        $entry=null; $status='ok'; $message=''; $publish=false;
        try {
            if (!IPS_SemaphoreEnter($queueLock,100)) return;
            try {
                $previous=$this->QueueState();
                $q=KSD_CommandQueue::Take($previous,microtime(true),$this->LastPowerAttempt());
                $entry=$q['active'];
                $publish=$q!==$previous;
                $this->SaveQueue($q);
            } finally { IPS_SemaphoreLeave($queueLock); }

            if ($entry===null) return;
            if ($entry['ident']==='FrostMode') {
                $this->SetFrostMode($entry['value']);
            } else {
                if (!$this->ReadPropertyBoolean('EnableControl') || !$this->GetValue('Online')) {
                    throw new RuntimeException('Heizung offline oder Schreibfreigabe deaktiviert. Befehl verworfen.');
                }
                $this->ValidateConfig();
                $before=$this->ReadDevice();
                $this->Record($before);
                $dp=$entry['ident']==='Power'?1:2;
                $value=$entry['value'];
                // A fresh user intent arriving during the read supersedes this one.
                if (KSD_CommandQueue::Superseded($this->QueueState(),$entry)) {
                    $status='superseded';
                    return;
                }
                if (microtime(true)-$entry['at'] > KSD_CommandQueue::TTL) {
                    $status='expired'; $message='Befehl abgelaufen; bitte erneut bedienen.';
                    return;
                }
                if ($before[$dp]!==$value) {
                    $session=$this->OpenSession($this->ReadAttributeString('CurrentIP'));
                    try {
                        // Recheck after handshake, before the irreversible device write.
                        if (KSD_CommandQueue::Superseded($this->QueueState(),$entry)) {
                            $status='superseded'; return;
                        }
                        if (microtime(true)-$entry['at'] > KSD_CommandQueue::TTL || !$this->ReadPropertyBoolean('EnableControl')) {
                            $status='expired'; $message='Befehl abgelaufen oder Schreibfreigabe deaktiviert.'; return;
                        }
                        $this->ReleaseFrostOwnership();
                        if ($dp===1) $this->SetBuffer('LastPowerAttempt',(string)microtime(true));
                        $session->WriteDP($dp,$value);
                    } finally { $session->Close(); }
                    IPS_Sleep(300);
                    $after=$this->ReadDevice();
                    $this->Record($after);
                    if ($after[$dp]!==$value) throw new RuntimeException('Schreibbefehl nicht durch Ruecklesen bestaetigt.');
                } elseif ($dp===1) {
                    $this->ReleaseFrostOwnership(); // explicit manual ON -> ON
                }
            }
        } catch (Throwable $e) {
            $status='error';
            $key=$this->ReadPropertyString('LocalKey');
            $message=$key===''?$e->getMessage():str_replace($key,'[REDACTED]',$e->getMessage());
            if ($entry!==null && $entry['ident']!=='FrostMode') {
                $this->RecordError($e);
                $this->SetTimerInterval('Poll',2000);
            }
        } finally {
            try {
                if ($entry!==null && IPS_SemaphoreEnter($queueLock,500)) {
                    try {
                        $q=KSD_CommandQueue::Finish($this->QueueState(),$entry,$status,$message);
                        // No deferred manual writes after communication failure.
                        if ($status==='error' && $entry['ident']!=='FrostMode') {
                            foreach ($q['pending'] as $ident=>$pending) {
                                if ($ident==='FrostMode') continue;
                                unset($q['pending'][$ident]);
                                $q=KSD_CommandQueue::Result($q,$pending,'error','Verbindung fehlgeschlagen; Befehl verworfen.');
                            }
                        }
                        $this->SaveQueue($q);
                    } finally { IPS_SemaphoreLeave($queueLock); }
                }
            } finally {
                IPS_SemaphoreLeave($deviceLock);
                if ($publish || $entry!==null) $this->PublishTile();
            }
        }
    }

    private function TileState(): string
    {
        $stamp=microtime(true);
        $valid = $this->ReadAttributeInteger('LastSuccess') > 0;
        $q=$this->QueueState();
        return json_encode([
            'stamp' => $stamp,
            'pending' => (object)$q['pending'],
            'active' => $q['active'],
            'results' => (object)$q['results'],
            'commandResult' => $q['last'],
            'online' => (bool)$this->GetValue('Online'),
            'power' => $valid ? (bool)$this->GetValue('Power') : null,
            'setpoint' => $valid ? (int)$this->GetValue('Setpoint') : null,
            'temperature' => $valid ? (int)$this->GetValue('Temperature') : null,
            'control' => $this->ReadPropertyBoolean('EnableControl'),
            'frost' => (bool)$this->GetValue('FrostMode'),
            'owned' => $this->ReadAttributeBoolean('FrostOwned'),
            'last' => $valid ? date('d.m. H:i:s', $this->ReadAttributeInteger('LastSuccess')) : '–',
            'error' => $this->ReadAttributeString('LastError')
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function PublishTile(): void
    {
        try { $this->UpdateVisualizationValue($this->TileState()); } catch (Throwable $e) { /* independent of hardware I/O */ }
    }

    public function GetVisualizationTile()
    {
        return str_replace('__INITIAL_STATE__', $this->TileState(), file_get_contents(__DIR__ . '/tile.html'));
    }

    public function Diagnose(): string
    {
        $dps = $this->ReadAttributeString('DPs');
        $last = $this->ReadAttributeInteger('LastSuccess');
        $q=$this->QueueState();
        return "=== KOENIGHAUS SMART DUAL 0.2.3 / Build 5 ===\n" . date('d.m.Y H:i:s') . "\n" .
            'Instanz: #' . $this->InstanceID . "\n" .
            'MAC: ' . $this->MAC() . "\n" .
            'IP: ' . $this->ReadAttributeString('CurrentIP') . "\n" .
            'Tuya: 3.5 / lokale PHP-Kommunikation' . "\n" .
            'Local Key: ' . (strlen($this->ReadPropertyString('LocalKey')) === 16 ? 'VORHANDEN' : 'FEHLT') . "\n" .
            'Schreibfreigabe: ' . ($this->ReadPropertyBoolean('EnableControl') ? 'JA' : 'NEIN') . "\n" .
            'Frostschutz: ' . ($this->GetValue('FrostMode') ? 'AUTOMATIK' : 'AUS') . "\n" .
            'Frostschutzgrenzen: EIN <= 1 C / AUS >= 3 C nur bei eigenem Heizzyklus; Sollwert bleibt unveraendert' . "\n" .
            'Frostschutz besitzt Heizzyklus: ' . ($this->ReadAttributeBoolean('FrostOwned') ? 'JA' : 'NEIN') . "\n" .
            'Manuelle Bedienung bei Frostautomatik: FREI (bei Schreibfreigabe)' . "\n" .
            'Online: ' . ($this->GetValue('Online') ? 'JA' : 'NEIN') . "\n" .
            'Letzter Erfolg: ' . ($last ? date('d.m.Y H:i:s', $last) : 'KEINER') . "\n" .
            'Fehler: ' . $this->ReadAttributeString('LastError') . "\n" .
            'Fehlerfolge: ' . $this->ReadAttributeInteger('Failures') . "\n" .
            'Befehle wartend: ' . count($q['pending']) . ' / aktiv: ' . ($q['active']['ident'] ?? 'KEINER') . "\n" .
            'Letzter Befehlsstatus: ' . ($q['last']['status'] ?? 'KEINER') . ' ' . ($q['last']['message'] ?? '') . "\n" .
            'DHCP-Suche: ' . ($this->ReadPropertyBoolean('DiscoverDHCP') ? 'JA' : 'NEIN') . "\n" .
            'Scanposition: ' . $this->ReadAttributeInteger('ScanCursor') . "\n" .
            'DPs (letzter bestaetigter Zustand): ' . $dps . "\n" .
            "DP 11 ist KEIN Nachweis fuer aktuelle Leistungsaufnahme.\nDiagnose selbst sendet keine Steuerbefehle. Poll kann bei aktiver Frostautomatik schalten.\n";
    }
}
