<?php

namespace Tests\Feature\Stats;

use App\Support\Stats\MaxMindGeoIp;
use App\Support\Stats\MaxMindReader;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MmdbWriter;
use Tests\TestCase;

class MaxMindReaderTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $bytes): string
    {
        $file = tempnam(sys_get_temp_dir(), 'mmdb');
        file_put_contents($file, $bytes);
        $this->files[] = $file;

        return $file;
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function recordSizes(): iterable
    {
        yield '24-bit records' => [24];
        yield '28-bit records' => [28];
        yield '32-bit records' => [32];
    }

    #[DataProvider('recordSizes')]
    public function test_it_finds_ipv4_and_ipv6_networks(int $recordSize): void
    {
        $writer = (new MmdbWriter($recordSize, buildEpoch: 1767225600))
            ->add('81.2.69.0/24', MmdbWriter::country('GB', 'United Kingdom'))
            ->add('89.160.20.112/28', MmdbWriter::country('SE', 'Sweden'))
            ->add('175.16.199.0/24', MmdbWriter::country('CN', 'China', 'AS'))
            ->add('2a02:cf40::/29', MmdbWriter::country('NO', 'Norway'))
            ->add('2001:480::/32', MmdbWriter::country('US', 'United States', 'NA'));

        $reader = new MaxMindReader($this->file($writer->build()));

        $this->assertSame('GB', $reader->get('81.2.69.160')['country']['iso_code']);
        $this->assertSame('United Kingdom', $reader->get('81.2.69.1')['country']['names']['en']);
        $this->assertTrue($reader->get('81.2.69.1')['country']['is_in_european_union']);
        $this->assertSame('SE', $reader->get('89.160.20.127')['country']['iso_code']);
        $this->assertNull($reader->get('89.160.20.128'));
        $this->assertSame('CN', $reader->get('175.16.199.37')['registered_country']['iso_code']);
        $this->assertSame('NO', $reader->get('2a02:cf40:1::5')['country']['iso_code']);
        $this->assertSame('US', $reader->get('2001:480:10::1')['country']['iso_code']);
        $this->assertNull($reader->get('2001:db8::1'));
        $this->assertNull($reader->get('127.0.0.1'));
        $this->assertNull($reader->get('10.1.2.3'));

        $this->assertSame(1767225600, $reader->buildEpoch());
        $this->assertSame('GeoLite2-Country', $reader->databaseType());
        $this->assertSame($recordSize, $reader->metadata()['record_size']);
        $this->assertSame(['en'], $reader->metadata()['languages']);
    }

    public function test_it_reads_ipv4_only_databases(): void
    {
        $reader = new MaxMindReader($this->file((new MmdbWriter(24, 4))->add('203.0.113.0/24', MmdbWriter::country('FI', 'Finland'))->build()));

        $this->assertSame('FI', $reader->get('203.0.113.9')['country']['iso_code']);
        $this->assertNull($reader->get('198.51.100.1'));
        $this->assertNull($reader->get('2001:db8::1'));
    }

    public function test_pointers_of_every_size_and_long_strings(): void
    {
        // A 600 kB value pushes later records past the 2-byte and 3-byte pointer ranges.
        $long = str_repeat('x', 600000);
        $writer = (new MmdbWriter(28))
            // offsets below 2 kB: 1-byte pointers
            ->add('1.0.0.0/24', ['note' => str_repeat('a', 100), 'country' => ['iso_code' => 'AU']])
            ->add('1.0.1.0/24', ['note' => str_repeat('b', 300), 'country' => ['iso_code' => 'AU'], 'list' => [1, 70000, 5000000000, 1.5, false]])
            // "tag" and "medium" start after 3 kB: 2-byte pointers
            ->add('1.0.2.0/24', ['filler' => str_repeat('c', 3000), 'tag' => 'medium'])
            ->add('1.0.3.0/24', ['note' => $long, 'country' => ['iso_code' => 'JP']]);

        // "n" is first written after 600 kB: 3-byte pointers
        for ($i = 0; $i < 200; $i++) {
            $writer->add("2.0.{$i}.0/24", ['country' => ['iso_code' => 'AU'], 'tag' => 'medium', 'n' => "network {$i}", 'note' => str_repeat('b', 300)]);
        }

        $reader = new MaxMindReader($this->file($writer->build()));

        $this->assertSame('AU', $reader->get('1.0.0.1')['country']['iso_code']);
        $this->assertSame([1, 70000, 5000000000, 1.5, false], $reader->get('1.0.1.1')['list']);
        $this->assertSame('medium', $reader->get('1.0.2.1')['tag']);
        $this->assertSame($long, $reader->get('1.0.3.1')['note']);
        $this->assertSame('JP', $reader->get('1.0.3.1')['country']['iso_code']);
        $this->assertSame(
            ['country' => ['iso_code' => 'AU'], 'tag' => 'medium', 'n' => 'network 199', 'note' => str_repeat('b', 300)],
            $reader->get('2.0.199.7'),
        );
        $this->assertSame('network 0', $reader->get('2.0.0.1')['n']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function damagedFiles(): iterable
    {
        yield 'empty' => [''];
        yield 'not a database' => [str_repeat('not a database ', 100)];
        yield 'truncated' => ['truncated'];
    }

    #[DataProvider('damagedFiles')]
    public function test_damaged_files_are_rejected(string $bytes): void
    {
        if ($bytes === 'truncated') {
            $full = (new MmdbWriter)->add('81.2.69.0/24', MmdbWriter::country('GB', 'United Kingdom'))->build();
            // Keep the metadata, drop most of the search tree and the data
            $bytes = substr($full, 0, 10).substr($full, (int) strrpos($full, "\xAB\xCD\xEFMaxMind.com"));
        }

        $this->expectException(RuntimeException::class);

        (new MaxMindReader($this->file($bytes)))->get('81.2.69.1');
    }

    public function test_the_geoip_service_reads_the_country_and_stops_using_old_files(): void
    {
        $writer = fn (int $days) => (new MmdbWriter(buildEpoch: now()->subDays($days)->getTimestamp()))
            ->add('81.2.69.0/24', MmdbWriter::country('GB', 'United Kingdom'))
            ->add('2a02:cf40::/29', ['registered_country' => ['iso_code' => 'no']])
            ->build();

        $fresh = new MaxMindGeoIp($this->file($writer(3)));
        $this->assertSame('GB', $fresh->country('81.2.69.1'));
        // Only a registered country: that one, in upper case
        $this->assertSame('NO', $fresh->country('2a02:cf40::1'));
        $this->assertNull($fresh->country('192.168.1.1'));
        $this->assertNull($fresh->country('not-an-ip'));
        $this->assertSame('ok', $fresh->status()['state']);
        $this->assertSame(3, $fresh->status()['age_days']);

        $stale = new MaxMindGeoIp($this->file($writer(40)));
        $this->assertSame('GB', $stale->country('81.2.69.1'));
        $this->assertSame('stale', $stale->status()['state']);

        $expired = new MaxMindGeoIp($this->file($writer(46)));
        $this->assertNull($expired->country('81.2.69.1'));
        $this->assertSame('expired', $expired->status()['state']);

        $missing = new MaxMindGeoIp(sys_get_temp_dir().'/does-not-exist-'.uniqid().'.mmdb');
        $this->assertNull($missing->country('81.2.69.1'));
        $this->assertSame('missing', $missing->status()['state']);

        $broken = new MaxMindGeoIp($this->file('garbage'));
        $this->assertNull($broken->country('81.2.69.1'));
        $this->assertSame('broken', $broken->status()['state']);
    }
}
