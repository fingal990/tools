<?php

namespace Tests\Support;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Builds small MaxMind DB (.mmdb) files for the tests, following the format specification
 * (https://maxmind.github.io/MaxMind-DB/). Repeated strings are written once and referenced
 * with pointers, as MaxMind's own databases do.
 */
final class MmdbWriter
{
    /**
     * @var list<array{left: int|array{data: int}|null, right: int|array{data: int}|null}>
     */
    private array $nodes = [['left' => null, 'right' => null]];

    private string $data = '';

    /**
     * @var array<string, int> string => offset in the data section
     */
    private array $strings = [];

    public function __construct(
        private readonly int $recordSize = 24,
        private readonly int $ipVersion = 6,
        private readonly string $databaseType = 'GeoLite2-Country',
        private readonly ?int $buildEpoch = null,
    ) {}

    /**
     * A GeoIP2-style country record.
     *
     * @return array<string, mixed>
     */
    public static function country(string $code, string $name, string $continent = 'EU'): array
    {
        return [
            'continent' => ['code' => $continent, 'geoname_id' => 6255148, 'names' => ['en' => $continent === 'EU' ? 'Europe' : 'Other']],
            'country' => ['geoname_id' => crc32($code) % 1000000, 'is_in_european_union' => $continent === 'EU', 'iso_code' => $code, 'names' => ['en' => $name]],
            'registered_country' => ['geoname_id' => crc32($code) % 1000000, 'iso_code' => $code, 'names' => ['en' => $name]],
        ];
    }

    public function add(string $cidr, mixed $record): self
    {
        [$address, $prefix] = explode('/', $cidr) + [1 => null];
        $packed = inet_pton($address);

        if ($packed === false) {
            throw new InvalidArgumentException("Invalid network {$cidr}");
        }

        $bits = strlen($packed) * 8;
        $prefix = $prefix === null ? $bits : (int) $prefix;

        if ($bits === 32 && $this->ipVersion === 6) {
            // IPv4 networks live under ::/96
            $packed = str_repeat("\0", 12).$packed;
            $prefix += 96;
        }

        $value = ['data' => $this->write($record)];
        $node = 0;

        for ($i = 0; $i < $prefix; $i++) {
            $side = ((ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1) ? 'right' : 'left';

            if ($i === $prefix - 1) {
                $this->nodes[$node][$side] = $value;
                break;
            }

            $child = $this->nodes[$node][$side];

            if (! is_int($child)) {
                // Empty, or a larger network that now has to be split
                $this->nodes[] = ['left' => $child, 'right' => $child];
                $child = count($this->nodes) - 1;
                $this->nodes[$node][$side] = $child;
            }

            $node = $child;
        }

        return $this;
    }

    public function build(): string
    {
        $count = count($this->nodes);
        $tree = '';

        foreach ($this->nodes as $node) {
            $left = $this->recordValue($node['left'], $count);
            $right = $this->recordValue($node['right'], $count);

            $tree .= match ($this->recordSize) {
                24 => substr(pack('N', $left), 1).substr(pack('N', $right), 1),
                28 => substr(pack('N', $left), 1).chr(((($left >> 24) & 0x0F) << 4) | (($right >> 24) & 0x0F)).substr(pack('N', $right), 1),
                32 => pack('N', $left).pack('N', $right),
            };
        }

        $metadata = (new self)->encode([
            'binary_format_major_version' => 2,
            'binary_format_minor_version' => 0,
            // now() follows $this->travelTo() in the tests
            'build_epoch' => $this->buildEpoch ?? Carbon::now()->getTimestamp(),
            'database_type' => $this->databaseType,
            'description' => ['en' => 'Test database'],
            'ip_version' => $this->ipVersion,
            'languages' => ['en'],
            'node_count' => $count,
            'record_size' => $this->recordSize,
        ], 0, false);

        return $tree.str_repeat("\0", 16).$this->data."\xAB\xCD\xEFMaxMind.com".$metadata;
    }

    /**
     * @param  int|array{data: int}|null  $record
     */
    private function recordValue(int|array|null $record, int $nodeCount): int
    {
        return match (true) {
            $record === null => $nodeCount,
            is_int($record) => $record,
            default => $nodeCount + 16 + $record['data'],
        };
    }

    /**
     * Appends a value to the data section and returns its offset.
     */
    private function write(mixed $value): int
    {
        if (is_string($value) && isset($this->strings[$value])) {
            return $this->strings[$value];
        }

        $offset = strlen($this->data);
        $this->data .= $this->encode($value, $offset, true);

        return $offset;
    }

    /**
     * @param  int  $start  offset in the data section where the encoded value will begin
     */
    private function encode(mixed $value, int $start, bool $pointers): string
    {
        if (is_string($value)) {
            if ($pointers && isset($this->strings[$value])) {
                return $this->pointer($this->strings[$value]);
            }

            if ($pointers) {
                $this->strings[$value] = $start;
            }

            return $this->control(2, strlen($value)).$value;
        }

        if (is_bool($value)) {
            return $this->control(14, $value ? 1 : 0);
        }

        if (is_int($value)) {
            $bytes = ltrim(pack('J', $value), "\0");
            $type = $value < 65536 ? 5 : ($value < 4294967296 ? 6 : 9);

            return $this->control($type, strlen($bytes)).$bytes;
        }

        if (is_float($value)) {
            return $this->control(3, 8).pack('E', $value);
        }

        if (is_array($value) && array_is_list($value) && $value !== []) {
            $out = $this->control(11, count($value));

            foreach ($value as $item) {
                $out .= $this->encode($item, $start + strlen($out), $pointers);
            }

            return $out;
        }

        if (is_array($value)) {
            $out = $this->control(7, count($value));

            foreach ($value as $key => $item) {
                $out .= $this->encode((string) $key, $start + strlen($out), $pointers);
                $out .= $this->encode($item, $start + strlen($out), $pointers);
            }

            return $out;
        }

        throw new InvalidArgumentException('Unsupported value '.get_debug_type($value));
    }

    private function control(int $type, int $size): string
    {
        $first = $type <= 7 ? $type << 5 : 0;
        $extended = $type > 7 ? chr($type - 7) : '';

        [$sizeBits, $sizeBytes] = match (true) {
            $size < 29 => [$size, ''],
            $size < 285 => [29, chr($size - 29)],
            $size < 65821 => [30, pack('n', $size - 285)],
            default => [31, substr(pack('N', $size - 65821), 1)],
        };

        return chr($first | $sizeBits).$extended.$sizeBytes;
    }

    private function pointer(int $offset): string
    {
        return match (true) {
            $offset < 2048 => chr(0x20 | ($offset >> 8)).chr($offset & 0xFF),
            $offset < 526336 => chr(0x28 | (($offset - 2048) >> 16)).pack('n', ($offset - 2048) & 0xFFFF),
            $offset < 134744064 => chr(0x30 | (($offset - 526336) >> 24)).substr(pack('N', ($offset - 526336) & 0xFFFFFF), 1),
            default => chr(0x38).pack('N', $offset),
        };
    }
}
