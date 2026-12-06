<?php

/** Native Tuya 3.5, 6699 / AES-128-GCM. No cloud requests. */
final class KSDTuya35
{
    private $socket = null;
    private string $sessionKey = '';
    private int $sequence = 1;
    private float $deadline;

    public function __construct(string $ip, string $key, callable $verifyMAC, ?float $deadline = null)
    {
        $this->deadline = min($deadline ?? INF, microtime(true) + 6.0);
        if (strlen($key) !== 16) throw new RuntimeException('Local Key ungueltig.');
        try {
            $remaining = $this->deadline - microtime(true);
            if ($remaining <= 0.01) throw new RuntimeException('TCP Verbindungszeit abgelaufen.');
            $this->socket = @stream_socket_client('tcp://' . $ip . ':6668', $errno, $errstr, min(2, $remaining), STREAM_CLIENT_CONNECT);
            if (!is_resource($this->socket)) throw new RuntimeException('TCP 6668 nicht erreichbar.');
            stream_set_blocking($this->socket, true);
            stream_set_timeout($this->socket, 2);
            // No protocol bytes before MAC verification.
            if (!$verifyMAC()) throw new RuntimeException('MAC nicht bestaetigt.');
            $localNonce = random_bytes(16);
            $this->Send(3, $localNonce, $key);
            $reply = $this->Receive($key, microtime(true) + 4);
            if ($reply['command'] !== 4) throw new RuntimeException('Unerwartete Handshake-Antwort.');
            $expected = hash_hmac('sha256', $localNonce, $key, true);
            $remoteNonce = null;
            foreach ([4, 0] as $offset) {
                $p = $reply['payload'];
                if (strlen($p) < $offset + 48 || ($offset === 4 && substr($p, 0, 4) !== "\0\0\0\0")) continue;
                if (hash_equals($expected, substr($p, $offset + 16, 32))) {
                    $remoteNonce = substr($p, $offset, 16);
                    break;
                }
            }
            if ($remoteNonce === null) throw new RuntimeException('Local Key / HMAC nicht bestaetigt.');
            $this->Send(5, hash_hmac('sha256', $remoteNonce, $key, true), $key);
            $tag = '';
            $derived = openssl_encrypt($localNonce ^ $remoteNonce, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, substr($localNonce, 0, 12), $tag, '', 16);
            if ($derived === false || strlen($derived) !== 16) throw new RuntimeException('Sitzungsschluessel ungueltig.');
            $this->sessionKey = $derived;
        } catch (Throwable $e) {
            $this->Close();
            throw $e;
        }
    }

    private function ReadExact(int $length, float $deadline): string
    {
        $deadline = min($deadline, $this->deadline);
        $buffer = '';
        while (strlen($buffer) < $length) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) throw new RuntimeException('TCP Empfangstimeout.');
            $timeout = min(2, $remaining);
            $seconds = (int)$timeout;
            stream_set_timeout($this->socket, $seconds, max(1, (int)(($timeout - $seconds) * 1000000)));
            $chunk = @fread($this->socket, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') throw new RuntimeException('TCP Empfang abgebrochen oder Timeout.');
            $buffer .= $chunk;
        }
        return $buffer;
    }

    private function Send(int $command, string $payload, string $key): void
    {
        if (!in_array($command, [3, 5, 13, 16], true)) throw new RuntimeException('Befehl gesperrt.');
        $header = pack('NnNNN', 0x00006699, 0, $this->sequence++, $command, strlen($payload) + 28);
        $iv = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($payload, 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, substr($header, 4), 16);
        if ($encrypted === false) throw new RuntimeException('AES-GCM Verschluesselung fehlgeschlagen.');
        $packet = $header . $iv . $encrypted . $tag . pack('N', 0x00009966);
        $offset = 0;
        $deadline = min(microtime(true) + 2, $this->deadline);
        while ($offset < strlen($packet)) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) throw new RuntimeException('TCP Sendetimeout.');
            $seconds = (int)$remaining;
            stream_set_timeout($this->socket, $seconds, max(1,(int)(($remaining-$seconds)*1000000)));
            $n = @fwrite($this->socket, substr($packet, $offset));
            if ($n === false || $n === 0) throw new RuntimeException('TCP Sendefehler.');
            $offset += $n;
        }
    }

    private function Receive(string $key, float $deadline): array
    {
        $header = $this->ReadExact(18, $deadline);
        $h = unpack('Nprefix/nreserved/Nsequence/Ncommand/Nlength', $header);
        if ($h['prefix'] !== 0x00006699 || $h['length'] < 28 || $h['length'] > 65536) throw new RuntimeException('Ungueltiger Tuya-Paketkopf.');
        $body = $this->ReadExact($h['length'] + 4, $deadline);
        if (substr($body, -4) !== pack('N', 0x00009966)) throw new RuntimeException('Ungueltiges Paketende.');
        $plain = openssl_decrypt(substr($body, 12, -20), 'aes-128-gcm', $key, OPENSSL_RAW_DATA, substr($body, 0, 12), substr($body, -20, 16), substr($header, 4));
        if ($plain === false) throw new RuntimeException('AES-GCM Authentifizierung fehlgeschlagen.');
        return ['command' => $h['command'], 'payload' => $plain];
    }

    private function DecodeDPs(string $payload): array
    {
        if (substr($payload, 0, 4) === "\0\0\0\0") $payload = substr($payload, 4);
        if (substr($payload, 0, 3) === '3.5') $payload = substr($payload, 15);
        $json = json_decode($payload, true);
        $values = is_array($json) ? ($json['dps'] ?? $json['data']['dps'] ?? []) : [];
        return is_array($values) ? $values : [];
    }

    public function Query(): array
    {
        $this->Send(16, '{}', $this->sessionKey);
        $dps = [];
        $deadline = microtime(true) + 5;
        for ($i = 0; $i < 5; $i++) {
            try {
                $reply = $this->Receive($this->sessionKey, $deadline);
                $dps = array_replace($dps, $this->DecodeDPs($reply['payload']));
            } catch (Throwable $e) {
                if (isset($dps[1], $dps[2], $dps[3])) return $dps;
                throw $e;
            }
            if (count($dps) >= 9 && isset($dps[1], $dps[2], $dps[3])) return $dps;
        }
        if (!isset($dps[1], $dps[2], $dps[3])) throw new RuntimeException('Unvollstaendige Statusantwort.');
        return $dps;
    }

    public function WriteDP(int $dp, mixed $value): void
    {
        if (!(($dp === 1 && is_bool($value)) || ($dp === 2 && is_int($value) && $value >= 5 && $value <= 30))) {
            throw new InvalidArgumentException('DP oder Wert nicht freigegeben.');
        }
        $json = json_encode(['protocol' => 5, 't' => time(), 'data' => ['dps' => (object)[(string)$dp => $value]]], JSON_THROW_ON_ERROR);
        $this->Send(13, '3.5' . str_repeat("\0", 12) . $json, $this->sessionKey);
        // ACKs vary; the caller will verify through an independent status query.
        // Read one authenticated reply if available before closing, without retrying the write.
        try { $this->Receive($this->sessionKey, microtime(true) + 1.2); } catch (Throwable $e) { /* readback decides */ }
    }

    public function Close(): void
    {
        if (is_resource($this->socket)) fclose($this->socket);
        $this->socket = null;
        $this->sessionKey = '';
    }

    public function __destruct() { $this->Close(); }
}
