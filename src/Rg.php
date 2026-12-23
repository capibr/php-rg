<?php

declare(strict_types=1);

namespace Capibr\Rg;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;
use Capibr\Cpf\Cpf;

/**
 * Validates the RG (carteira de identidade) number, and the Carteira de Identidade
 * Nacional (CIN), whose number is the CPF.
 *
 * Each state numbers its own RGs (Lei 7.116/1983 leaves the number to the issuing body),
 * and no state publishes a check-digit rule that could be confirmed in an official
 * source. So an RG is checked for its shape only: digits, optionally ending in X, 5 to 14
 * characters once separators are dropped. With $cin the number is a CPF and its check
 * digits are verified (Decreto 10.977/2022, art. 3).
 *
 * Use it as an object (`(new Rg($value, uf: 'SP'))->validate()`, with allow and deny lists)
 * or through the static shortcuts, which mirror the TypeScript helpers:
 *
 * | PHP                                     | TypeScript                    |
 * | --------------------------------------- | ----------------------------- |
 * | `Rg::validateValue($v, $uf, $cin)`      | `validate(v, { uf, cin })`    |
 * | `Rg::isValidValue($v, $uf, $cin)`       | `isValid(v, { uf, cin })`     |
 * | `Rg::infoValue($v, $uf, $cin)`          | `info(v, { uf, cin })`        |
 * | `Rg::formatValue($v, $uf, $cin)`        | `format(v, { uf, cin })`      |
 * | `Rg::stripValue($v, $uf, $cin)`         | `strip(v, { uf, cin })`       |
 * | `Rg::generate($cin, $formatted)`        | `generate({ cin, formatted })`|
 *
 * @api
 */
final class Rg extends AbstractValidatableDocument
{
    /** The 27 federative units. */
    private const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    private readonly ?string $uf;

    private readonly bool $ufUnknown;

    /**
     * @param string $value The number as typed, masked or not.
     * @param string|null $uf The issuing state (UF abbreviation, any case, ASCII whitespace
     *                        allowed). Echoed back in meta; a value that names no state
     *                        makes the number unknown_uf.
     * @param bool $cin Read the number as a Carteira de Identidade Nacional (a CPF).
     */
    public function __construct(string $value, ?string $uf = null, private readonly bool $cin = false)
    {
        parent::__construct($value);
        $given = $uf === null ? null : strtoupper(preg_replace('/[\x09-\x0D\x20]/', '', $uf) ?? '');
        $this->ufUnknown = $given !== null && !in_array($given, self::UFS, true);
        $this->uf = $this->ufUnknown ? null : $given;
    }

    /** Validates $value and returns the rich result (valid, reason, normalized, meta). */
    public static function validateValue(string $value, ?string $uf = null, bool $cin = false): ValidationResult
    {
        return (new self($value, $uf, $cin))->validate();
    }

    /** True when $value is a valid RG (or CIN, with $cin), masked or not. */
    public static function isValidValue(string $value, ?string $uf = null, bool $cin = false): bool
    {
        return (new self($value, $uf, $cin))->isValid();
    }

    /** Kind, state and whether check digits were verified, or null when not valid. */
    public static function infoValue(string $value, ?string $uf = null, bool $cin = false): ?RgInfo
    {
        return (new self($value, $uf, $cin))->info();
    }

    /** A CIN gets the CPF mask; an RG is returned without separators (there is no national mask). */
    public static function formatValue(string $value, ?string $uf = null, bool $cin = false): string
    {
        return (new self($value, $uf, $cin))->format();
    }

    /** Removes the separators (a CIN keeps digits only; an RG keeps digits, letters and the rest). */
    public static function stripValue(string $value, ?string $uf = null, bool $cin = false): string
    {
        return (new self($value, $uf, $cin))->strip();
    }

    /**
     * Generates a number for test data: a CPF when $cin is true, otherwise 9 random digits
     * (an RG's shape; no state's check digit is computed, as none could be confirmed).
     *
     * @param bool $cin Generate a CIN (a valid CPF).
     * @param bool $formatted When true, a CIN comes masked as a CPF (000.000.000-00).
     */
    public static function generate(bool $cin = false, bool $formatted = false): string
    {
        return $cin ? Cpf::generate($formatted) : Random::randomDigits(9);
    }

    /**
     * Kind, state and whether check digits were verified, for a valid number; null when it
     * is not valid or was accepted by the allow list only.
     */
    public function info(): ?RgInfo
    {
        $meta = $this->validate()->meta;

        return $meta === null ? null : new RgInfo($this->cin ? 'cin' : 'rg', $meta->uf, $this->cin);
    }

    protected function documentName(): string
    {
        return 'rg';
    }

    /**
     * A CIN keeps the CPF's digits only. An RG drops ASCII whitespace, dots, hyphens and
     * slashes and uppercases ASCII letters; any other character is kept, so that validation
     * reports it as invalid_format.
     */
    protected function sanitize(string $value): string
    {
        return $this->cin
            ? preg_replace('/\D/', '', $value) ?? ''
            : strtoupper(preg_replace('/[\x09-\x0D\x20.\-\/]/', '', $value) ?? '');
    }

    protected function doValidate(): ?ReasonCode
    {
        $reason = $this->cin ? Cpf::validateValue($this->raw())->reason : $this->shapeReason();
        if ($reason !== null) {
            return $reason;
        }

        return $this->ufUnknown ? ReasonCode::UnknownUf : null;
    }

    /** The state passed in, and the kind of number ('rg' or 'cin'). */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(uf: $this->uf, type: $this->cin ? 'cin' : 'rg');
    }

    /** A CIN takes the CPF mask (000.000.000-00); an RG has no national mask. */
    protected function mask(string $stripped): string
    {
        return $this->cin ? Cpf::formatValue($stripped) : $stripped;
    }

    /** Digits, optionally ending in X, 5 to 14 characters. */
    private function shapeReason(): ?ReasonCode
    {
        $value = $this->sanitize($this->raw());
        if (preg_match('/^\d*X?$/', $value) !== 1) {
            return ReasonCode::InvalidFormat;
        }
        $length = strlen($value);

        return $length < 5 || $length > 14 ? ReasonCode::WrongLength : null;
    }
}
