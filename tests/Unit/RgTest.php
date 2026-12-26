<?php

declare(strict_types=1);

use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Core\Support\Random;
use Capibr\Rg\Rg;
use Capibr\Rg\RgInfo;

function rgReason(string $value, ?string $uf = null, bool $cin = false): ?string
{
    return (new Rg($value, $uf, $cin))->validate()->reason?->value;
}

afterEach(function () {
    Random::useSource(null);
});

describe('RG shape', function () {
    it('accepts digits, optionally ending in X, from 5 to 14 characters', function () {
        expect(rgReason('1234'))->toBe('wrong_length')
            ->and(rgReason('12345'))->toBeNull()
            ->and(rgReason('1234X'))->toBeNull()
            ->and(rgReason('12345678901234'))->toBeNull()
            ->and(rgReason('123456789012345'))->toBe('wrong_length')
            ->and(rgReason('1234567890123X'))->toBeNull()
            ->and(rgReason('1234567890123XX'))->toBe('invalid_format');
    });

    it('takes X at the end only, in any case', function () {
        expect(rgReason('12345678x'))->toBeNull()
            ->and(Rg::stripValue('12345678x'))->toBe('12345678X')
            ->and(rgReason('X12345678'))->toBe('invalid_format')
            ->and(rgReason('1234X5678'))->toBe('invalid_format')
            ->and(rgReason('12345678Y'))->toBe('invalid_format')
            ->and(rgReason('ABCDEFGH'))->toBe('invalid_format');
    });

    it('drops ASCII whitespace, dots, hyphens and slashes', function () {
        foreach (["\t", "\n", "\v", "\f", "\r", ' ', '.', '-', '/'] as $sep) {
            expect(Rg::stripValue("12{$sep}345{$sep}678{$sep}9"))->toBe('123456789');
        }
    });

    it('keeps any other character, so that it is reported as invalid_format', function () {
        foreach (['_', ',', '\\', '(', "\0", "\u{a0}", "\u{2028}", "\u{ff11}", 'é', "\u{85}"] as $other) {
            $value = "12345678{$other}";
            expect(Rg::stripValue($value))->toBe($value)
                ->and(rgReason($value))->toBe('invalid_format');
        }
        expect(Rg::stripValue('ab'))->toBe('AB')
            ->and(Rg::stripValue("\u{17f}"))->toBe("\u{17f}")
            ->and(rgReason("12345678\n"))->toBeNull();
    });

    it('has no mask', function () {
        expect(Rg::formatValue('12.345.678-9'))->toBe('123456789')
            ->and(Rg::formatValue('529.982.247-25'))->toBe('52998224725')
            ->and(Rg::formatValue('12.345.678-9', 'SP'))->toBe('123456789');
    });
});

describe('RG issuing state', function () {
    it('accepts the 27 UFs in any case, trimmed as trim() does, and echoes them in meta', function () {
        foreach (explode(' ', 'AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO') as $uf) {
            expect(Rg::validateValue('123456789', $uf)->meta?->uf)->toBe($uf)
                ->and(Rg::validateValue('123456789', strtolower($uf))->meta?->uf)->toBe($uf);
        }
        foreach (["\t", "\n", "\v", "\0", "\r", ' '] as $sep) {
            expect(Rg::infoValue('123456789', "{$sep}sp{$sep}")?->uf)->toBe('SP');
        }
    });

    it('reports inner whitespace and the form feed as unknown_uf', function () {
        foreach (["\t", "\n", "\v", "\f", "\r", ' '] as $sep) {
            expect(rgReason('123456789', "s{$sep}p"))->toBe('unknown_uf');
        }
        expect(rgReason('123456789', "\fsp"))->toBe('unknown_uf');
    });

    it('reports a value that names no state as unknown_uf, after the shape', function () {
        expect(rgReason('123456789', 'XX'))->toBe('unknown_uf')
            ->and(rgReason('123456789', ''))->toBe('unknown_uf')
            ->and(rgReason('123456789', '35'))->toBe('unknown_uf')
            ->and(rgReason('123456789', "\u{17f}p"))->toBe('unknown_uf')
            ->and(rgReason('1234', 'XX'))->toBe('wrong_length');
    });

    it('treats a missing state as none', function () {
        expect(Rg::infoValue('123456789'))->toEqual(new RgInfo('rg', null, false))
            ->and(Rg::infoValue('123456789', null)?->uf)->toBeNull();
    });
});

describe('CIN (Carteira de Identidade Nacional)', function () {
    it('validates the number as a CPF and says the check digits were verified', function () {
        $rg = new Rg('529.982.247-25', 'SP', true);
        expect($rg->validate()->reason)->toBeNull()
            ->and($rg->info())->toEqual(new RgInfo('cin', 'SP', true))
            ->and($rg->validate()->meta?->type)->toBe('cin')
            ->and($rg->format())->toBe('529.982.247-25')
            ->and($rg->strip())->toBe('52998224725');
    });

    it('gives the CPF reasons', function () {
        expect(rgReason('529.982.247-24', cin: true))->toBe('bad_check_digit')
            ->and(rgReason('000.000.000-00', cin: true))->toBe('known_invalid')
            ->and(rgReason('529.982.247', cin: true))->toBe('wrong_length')
            ->and(rgReason('529.982.247-25', 'XX', true))->toBe('unknown_uf');
    });

    it('is off unless cin is true', function () {
        expect(Rg::isValidValue('529.982.247-24'))->toBeTrue()
            ->and(Rg::infoValue('529.982.247-24', cin: false)?->checked)->toBeFalse()
            ->and(Rg::isValidValue('529.982.247-24', cin: true))->toBeFalse();
    });
});

describe('RG info(), lists and exceptions', function () {
    it('info() is null for an invalid number and for an allow-listed one', function () {
        $rg = (new Rg('12'))->allowList(['12']);
        expect(Rg::infoValue('1234'))->toBeNull()
            ->and($rg->isValid())->toBeTrue()
            ->and($rg->info())->toBeNull();
    });

    it('denyList() compares without separators', function () {
        expect((new Rg('12.345.678-x'))->denyList(['12345678X'])->validate()->reason)->toBe(ReasonCode::Denied)
            ->and((new Rg('52998224725', cin: true))->denyList(['529.982.247-25'])->validate()->reason)->toBe(ReasonCode::Denied);
    });

    it('validateOrFail() throws with the document name', function () {
        (new Rg('123456789'))->validateOrFail();
        try {
            (new Rg('1234'))->validateOrFail();
            $this->fail('no exception');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('rg')
                ->and($e->reason)->toBe(ReasonCode::WrongLength);
        }
    });
});

describe('Rg::generate()', function () {
    it('generates 9 random digits for an RG (500 samples)', function () {
        for ($i = 0; $i < 500; $i++) {
            $value = Rg::generate();
            expect($value)->toMatch('/^\d{9}$/')
                ->and(Rg::isValidValue($value))->toBeTrue();
        }
        Random::useSource(fn (int $min, int $max): int => $min);
        expect(Rg::generate(false, true))->toBe('000000000');
    });

    it('generates a CPF for a CIN, masked when asked (500 samples)', function () {
        for ($i = 0; $i < 500; $i++) {
            $value = Rg::generate(true);
            expect($value)->toMatch('/^\d{11}$/')
                ->and(Rg::isValidValue($value, cin: true))->toBeTrue()
                ->and(Rg::generate(true, true))->toMatch('/^\d{3}\.\d{3}\.\d{3}-\d{2}$/');
        }
        expect(Rg::generate(true, false))->toMatch('/^\d{11}$/');
    });
});
