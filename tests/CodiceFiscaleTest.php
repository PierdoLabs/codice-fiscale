<?php

namespace PierdoLabs\CodiceFiscale\Tests;

use PHPUnit\Framework\TestCase;
use PierdoLabs\CodiceFiscale\CodiceFiscale;
use PierdoLabs\CodiceFiscale\InvalidCodiceFiscaleException;
use PierdoLabs\CodiceFiscale\Places;

final class CodiceFiscaleTest extends TestCase
{
    /** @var array */
    private static $v;
    /** @var \DateTimeImmutable */
    private static $today;

    public static function setUpBeforeClass(): void
    {
        self::$v = json_decode(file_get_contents(__DIR__ . '/vectors.json'), true);
        self::$today = new \DateTimeImmutable(self::$v['today']);
    }

    protected function tearDown(): void
    {
        CodiceFiscale::setPlaceValidator(null);
        CodiceFiscale::setMessages([]);
    }

    public function testGenerate(): void
    {
        foreach (self::$v['generate'] as $t) {
            $this->assertSame(
                $t['expected'],
                CodiceFiscale::generate($t['surname'], $t['name'], $t['birthDate'], $t['gender'], $t['place'], $t['province']),
                json_encode($t)
            );
        }
    }

    public function testValidAndDecode(): void
    {
        foreach (self::$v['valid'] as $t) {
            $this->assertSame([], CodiceFiscale::validate($t['code'], self::$today), $t['code']);
            $d = CodiceFiscale::decode($t['code'], self::$today);
            $this->assertSame($t['gender'], $d->gender, $t['code']);
            $this->assertSame($t['birthDate'], $d->birthDate->format('Y-m-d'), $t['code']);
            $this->assertSame($t['placeCode'], $d->placeCode, $t['code']);
            $this->assertSame($t['placeName'], $d->place->name, $t['code']);
            $this->assertSame($t['province'], $d->place->province, $t['code']);
            $this->assertSame($t['omocodiaLevel'], $d->omocodiaLevel, $t['code']);
            $this->assertSame($t['province'] === null, $d->isForeignBorn(), $t['code']);
        }
    }

    public function testInvalid(): void
    {
        foreach (self::$v['invalid'] as $t) {
            $this->assertSame($t['errors'], array_keys(CodiceFiscale::validate($t['code'], self::$today)), $t['code']);
            $this->assertFalse(CodiceFiscale::isValid($t['code'], self::$today), $t['code']);
        }
    }

    public function testDecodeInvalidThrows(): void
    {
        try {
            CodiceFiscale::decode('RSSMRA80A01H501X');
            $this->fail('eccezione attesa');
        } catch (InvalidCodiceFiscaleException $e) {
            $this->assertSame(['CHECK_CHAR'], array_keys($e->getErrors()));
        }
    }

    public function testOmocodes(): void
    {
        $o = self::$v['omocodes'];
        $this->assertSame($o['expected'], CodiceFiscale::omocodes($o['code']));
        foreach ($o['expected'] as $level => $code) {
            $this->assertSame($level + 1, CodiceFiscale::decode($code)->omocodiaLevel);
            $this->assertSame(substr($o['code'], 0, 15), substr(CodiceFiscale::baseCode($code), 0, 15));
        }
    }

    public function testNameCodes(): void
    {
        foreach (self::$v['names'] as $t) {
            $actual = $t['kind'] === 'name' ? CodiceFiscale::nameCode($t['input']) : CodiceFiscale::surnameCode($t['input']);
            $this->assertSame($t['expected'], $actual, $t['input']);
        }
        $this->assertTrue(CodiceFiscale::matchesName('RSSMRA80A01H501U', 'Rossi', 'Mario'));
        $this->assertFalse(CodiceFiscale::matchesName('RSSMRA80A01H501U', 'Rossi', 'Luigi'));
        $this->assertTrue(CodiceFiscale::matchesName('RSSMRA80A01H501U', 'Rossi', 'Maria')); // stesso codice MRA
    }

    public function testCenturyFollowsPlaceValidity(): void
    {
        // 25 -> 2025 incompatibile con ACQUALUNGA (soppresso nel 1927): deve scegliere 1925
        $this->assertSame('1925-06-01', CodiceFiscale::decode('BNCLCU25H01A036W', self::$today)->birthDate->format('Y-m-d'));
        // A001 è solo rinominato (ABANO -> ABANO TERME): il codice resta valido, vince 2020
        $this->assertSame('ABANO TERME', CodiceFiscale::decode('BNCLCU20H01A001Z', self::$today)->place->name);
        // senza vincoli di luogo vince il secolo più recente non futuro
        $this->assertSame('2025-04-09', CodiceFiscale::decode('MRTMTT25D09F205Z', self::$today)->birthDate->format('Y-m-d'));
        $this->assertSame('1925-04-09', CodiceFiscale::decode('MRTMTT25D09F205Z', new \DateTimeImmutable('2025-01-01'))->birthDate->format('Y-m-d'));
    }

    public function testPlaceValidator(): void
    {
        $seen = [];
        CodiceFiscale::setPlaceValidator(function (string $code) use (&$seen) {
            $seen[] = $code;
            return $code === 'H501';
        });
        $this->assertTrue(CodiceFiscale::isValid('DLCFNC01L46H50MJ'));
        $this->assertFalse(CodiceFiscale::isValid('MRTMTT25D09F205Z'));
        $this->assertSame(['H501', 'F205'], $seen);
    }

    public function testCustomMessages(): void
    {
        CodiceFiscale::setMessages([CodiceFiscale::ERR_CHECK_CHAR => 'Wrong check character']);
        $this->assertSame(['CHECK_CHAR' => 'Wrong check character'], CodiceFiscale::validate('RSSMRA80A01H501X'));
    }

    public function testGenerateErrors(): void
    {
        foreach ([
            ['Rossi', 'Mario', '1980-02-30', 'M', 'Roma'],
            ['Rossi', 'Mario', '1980-01-01', 'X', 'Roma'],
            ['', 'Mario', '1980-01-01', 'M', 'Roma'],
            ['Rossi', 'Mario', '1980-01-01', 'M', 'Atlantide'],
            ['Rossi', 'Mario', '1980-01-01', 'M', 'San Teodoro'], // omonimi ME / NU
        ] as $args) {
            try {
                CodiceFiscale::generate(...$args);
                $this->fail('eccezione attesa: ' . json_encode($args));
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testPlaces(): void
    {
        $this->assertSame('ROMA', Places::byCode('H501')->name);
        $this->assertSame('TN', Places::byCode('A952', new \DateTimeImmutable('1925-01-01'))->province);
        $this->assertSame('BZ', Places::byCode('A952')->province);
        $this->assertSame('A952', Places::search('Bozen')[0]->code);
        $this->assertSame('Z404', Places::search("stati uniti d'america")[0]->code);
        $this->assertSame('Z112', Places::search('Germany')[0]->code);
        $this->assertTrue(Places::byCode('Z118')->isForeign());
        $this->assertFalse(Places::byCode('Z118')->isActive());
        $this->assertNull(Places::byCode('Z999'));
    }

    public function testNoPhpWarningsOnGarbage(): void
    {
        set_error_handler(function ($no, $msg) {
            throw new \ErrorException($msg, 0, $no);
        });
        try {
            foreach (['', ' ', '0000000000000000', '????????????????', 'ÀÀÀÀÀÀÀÀ', str_repeat('Z', 16), 'RSSMRA80A01H50'] as $c) {
                $this->assertFalse(CodiceFiscale::isValid($c));
                $this->assertFalse(CodiceFiscale::matchesName($c, 'Rossi', 'Mario'));
            }
        } finally {
            restore_error_handler();
        }
    }
}
