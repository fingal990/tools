<?php

namespace App\Support\Stats;

use RuntimeException;

/**
 * Minimal reader for MaxMind DB files (.mmdb, format 2.x), e.g. GeoLite2-Country.
 * https://maxmind.github.io/MaxMind-DB/
 *
 * Only what the visit statistics need: open a file, look up one IP address, read the
 * metadata. Reads the file in small pieces, so a request never loads the whole database.
 * Decoding is bounded (nesting depth, number of values, bytes) as the specification
 * recommends for files that might be damaged.
 */
final class MaxMindReader
{
    private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

    private const METADATA_MAX_SIZE = 131072;

    private const MAX_DEPTH = 512;

    private const MAX_VALUES = 65536;

    private const MAX_BYTES = 4194304;

    /**
     * @var resource
     */
    private $handle;

    private int $fileSize;

    private int $nodeCount;

    private int $recordSize;

    private int $nodeBytes;

    private int $ipVersion;

    private int $treeSize;

    private int $dataStart;

    private ?int $ipv4Start = null;

    /**
     * @var array<string, mixed>
     */
    private array $metadata;

    private int $values = 0;

    private int $bytes = 0;

    public function __construct(string $file)
    {
        $handle = is_file($file) && is_readable($file) ? @fopen($file, 'rb') : false;

        if ($handle === false) {
            throw new RuntimeException("Cannot open the MaxMind database {$file}.");
        }

        $this->handle = $handle;
        $this->fileSize = (int) filesize($file);
        $this->metadata = $this->readMetadata();

        $this->nodeCount = $this->metaInt('node_count');
        $this->recordSize = $this->metaInt('record_size');
        $this->ipVersion = $this->metaInt('ip_version');

        if ((int) ($this->metadata['binary_format_major_version'] ?? 0) !== 2
            || $this->recordSize < 24 || $this->recordSize % 4 !== 0 || $this->recordSize > 32
            || ! in_array($this->ipVersion, [4, 6], true)) {
            throw new RuntimeException('Unsupported MaxMind database format.');
        }

        $this->nodeBytes = intdiv($this->recordSize * 2, 8);
        $this->treeSize = $this->nodeBytes * $this->nodeCount;
        $this->dataStart = $this->treeSize + 16;

        if ($this->dataStart > $this->fileSize) {
            throw new RuntimeException('The MaxMind database is damaged (search tree larger than the file).');
        }
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->metadata;
    }

    public function buildEpoch(): int
    {
        return (int) ($this->metadata['build_epoch'] ?? 0);
    }

    public function databaseType(): string
    {
        return (string) ($this->metadata['database_type'] ?? '');
    }

    /**
     * The data record of the network the address belongs to, or null when it is not in the
     * database (e.g. private addresses).
     */
    public function get(string $ip): mixed
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            throw new RuntimeException('Not an IP address.');
        }

        $bitCount = strlen($packed) * 8;

        if ($bitCount === 128 && $this->ipVersion === 4) {
            // IPv6 address in an IPv4-only database
            return null;
        }

        $node = $bitCount === 32 && $this->ipVersion === 6 ? $this->ipv4Start() : 0;

        for ($i = 0; $i < $bitCount && $node < $this->nodeCount; $i++) {
            $bit = (ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = $this->record($node, $bit);
        }

        // Equal to the node count: no data. Still below it: ran out of address bits.
        if ($node <= $this->nodeCount) {
            return null;
        }

        $offset = $node - $this->nodeCount - 16;

        if ($offset < 0 || $this->dataStart + $offset >= $this->fileSize) {
            throw new RuntimeException('The MaxMind database is damaged (record outside the data section).');
        }

        $this->values = 0;
        $this->bytes = 0;

        return $this->decode($offset, $this->dataStart, 0)[0];
    }

    /**
     * IPv4 addresses live under ::/96 in an IPv6 tree: follow 96 left branches once.
     */
    private function ipv4Start(): int
    {
        if ($this->ipv4Start !== null) {
            return $this->ipv4Start;
        }

        $node = 0;

        for ($i = 0; $i < 96 && $node < $this->nodeCount; $i++) {
            $node = $this->record($node, 0);
        }

        return $this->ipv4Start = $node;
    }

    private function record(int $node, int $right): int
    {
        $bytes = $this->read($node * $this->nodeBytes, $this->nodeBytes);

        return match ($this->recordSize) {
            24 => $this->uint(substr($bytes, $right ? 3 : 0, 3)),
            28 => $right
                ? ((ord($bytes[3]) & 0x0F) << 24) | $this->uint(substr($bytes, 4, 3))
                : ((ord($bytes[3]) & 0xF0) << 20) | $this->uint(substr($bytes, 0, 3)),
            32 => $this->uint(substr($bytes, $right ? 4 : 0, 4)),
            default => throw new RuntimeException('Unsupported record size.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(): array
    {
        $length = min(self::METADATA_MAX_SIZE, $this->fileSize);
        $tail = $this->read($this->fileSize - $length, $length);
        $position = strrpos($tail, self::METADATA_MARKER);

        if ($position === false) {
            throw new RuntimeException('Not a MaxMind database (no metadata).');
        }

        $start = $this->fileSize - $length + $position + strlen(self::METADATA_MARKER);
        $this->values = 0;
        $this->bytes = 0;
        $metadata = $this->decode(0, $start, 0)[0];

        if (! is_array($metadata)) {
            throw new RuntimeException('The MaxMind database is damaged (metadata is not a map).');
        }

        return $metadata;
    }

    private function metaInt(string $key): int
    {
        $value = $this->metadata[$key] ?? null;

        if (! is_int($value) || $value < 0) {
            throw new RuntimeException("The MaxMind database has no valid {$key}.");
        }

        return $value;
    }

    /**
     * Decodes the field at $offset of the section starting at $base.
     *
     * @return array{0: mixed, 1: int} the value and the offset after the field
     */
    private function decode(int $offset, int $base, int $depth): array
    {
        if ($depth > self::MAX_DEPTH || ++$this->values > self::MAX_VALUES) {
            throw new RuntimeException('The MaxMind database is damaged (record too large).');
        }

        $control = ord($this->read($base + $offset, 1));
        $offset++;
        $type = $control >> 5;

        if ($type === 1) {
            // Pointer: 001SSVVV
            $size = ($control >> 3) & 0x3;
            $bytes = $this->read($base + $offset, $size + 1);
            $offset += $size + 1;
            $value = $control & 0x7;
            $target = match ($size) {
                0 => ($value << 8) | ord($bytes),
                1 => (($value << 16) | $this->uint($bytes)) + 2048,
                2 => (($value << 24) | $this->uint($bytes)) + 526336,
                default => $this->uint($bytes),
            };

            $this->values--;

            return [$this->decode($target, $base, $depth + 1)[0], $offset];
        }

        if ($type === 0) {
            $type = 7 + ord($this->read($base + $offset, 1));
            $offset++;

            if ($type < 8) {
                throw new RuntimeException('The MaxMind database is damaged (invalid extended type).');
            }
        }

        $size = $control & 0x1F;

        if ($size >= 29) {
            $extra = $size - 28;
            $size = [29, 285, 65821][$extra - 1] + $this->uint($this->read($base + $offset, $extra));
            $offset += $extra;
        }

        switch ($type) {
            case 7: // map
                $map = [];

                for ($i = 0; $i < $size; $i++) {
                    [$key, $offset] = $this->decode($offset, $base, $depth + 1);
                    [$map[(string) $key], $offset] = $this->decode($offset, $base, $depth + 1);
                }

                return [$map, $offset];

            case 11: // array
                $list = [];

                for ($i = 0; $i < $size; $i++) {
                    [$list[], $offset] = $this->decode($offset, $base, $depth + 1);
                }

                return [$list, $offset];

            case 14: // boolean, the size is the value
                return [$size !== 0, $offset];
        }

        $this->bytes += $size;

        if ($this->bytes > self::MAX_BYTES) {
            throw new RuntimeException('The MaxMind database is damaged (record too large).');
        }

        $payload = $size > 0 ? $this->read($base + $offset, $size) : '';
        $offset += $size;

        return match ($type) {
            2 => [$payload, $offset], // UTF-8 string
            4 => [$payload, $offset], // bytes
            3 => [$size === 8 ? unpack('E', $payload)[1] : throw new RuntimeException('Invalid double.'), $offset],
            15 => [$size === 4 ? unpack('G', $payload)[1] : throw new RuntimeException('Invalid float.'), $offset],
            5, 6 => [$this->uint($payload), $offset],
            8 => [$size === 4 ? unpack('l', pack('L', $this->uint($payload)))[1] : $this->uint($payload), $offset],
            // uint64 above PHP_INT_MAX and uint128 are returned as hexadecimal strings
            9, 10 => [$size <= 7 || ($size === 8 && ord($payload[0]) < 0x80) ? $this->uint($payload) : '0x'.bin2hex($payload), $offset],
            default => throw new RuntimeException("The MaxMind database is damaged (unknown type {$type})."),
        };
    }

    private function uint(string $bytes): int
    {
        $value = 0;

        for ($i = 0, $length = strlen($bytes); $i < $length; $i++) {
            $value = ($value << 8) | ord($bytes[$i]);
        }

        return $value;
    }

    private function read(int $offset, int $length): string
    {
        if ($length === 0) {
            return '';
        }

        if ($offset < 0 || $offset + $length > $this->fileSize || fseek($this->handle, $offset) !== 0) {
            throw new RuntimeException('The MaxMind database is damaged (read outside the file).');
        }

        $data = '';

        while (strlen($data) < $length) {
            $chunk = fread($this->handle, $length - strlen($data));

            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Cannot read the MaxMind database.');
            }

            $data .= $chunk;
        }

        return $data;
    }
}
