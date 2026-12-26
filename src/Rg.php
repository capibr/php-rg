<?php

declare(strict_types=1);

namespace Capibr\Rg;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;
use Capibr\Core\Support\Uf;
use Capibr\Cpf\Cpf;

/**
 * Valida o número do RG (carteira de identidade) e da Carteira de Identidade Nacional
 * (CIN), cujo número é o CPF.
 *
 * Cada estado numera os próprios RGs (a Lei 7.116/1983 deixa o número com o órgão
 * emissor), e nenhum estado publica uma regra de dígito verificador que pudesse ser
 * confirmada em fonte oficial. Por isso o RG é verificado só pelo formato: dígitos,
 * opcionalmente terminando em X, de 5 a 14 caracteres depois de removidos os separadores.
 * Com $cin, o número é um CPF e seus dígitos verificadores são conferidos (Decreto
 * 10.977/2022, art. 3º).
 *
 * Use como objeto (`(new Rg($value, uf: 'SP'))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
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
    private readonly ?string $uf;

    private readonly bool $ufUnknown;

    /**
     * @param string $value O número como foi digitado, com ou sem máscara.
     * @param string|null $uf O estado emissor: a sigla da UF em qualquer caixa (só as letras
     *                        ASCII), com o que trim() remove permitido nas pontas (' sp ') e
     *                        nenhum outro espaço ('S P' não é estado), lida por
     *                        {@see Uf::normalize()}. Volta no meta; um valor que não nomeia
     *                        nenhum estado torna o número unknown_uf.
     * @param bool $cin Lê o número como Carteira de Identidade Nacional (um CPF).
     */
    public function __construct(string $value, ?string $uf = null, private readonly bool $cin = false)
    {
        parent::__construct($value);
        $this->uf = $uf === null ? null : Uf::normalize($uf);
        $this->ufUnknown = $uf !== null && $this->uf === null;
    }

    /** Valida $value e devolve o resultado completo (valid, reason, normalized, meta). */
    public static function validateValue(string $value, ?string $uf = null, bool $cin = false): ValidationResult
    {
        return (new self($value, $uf, $cin))->validate();
    }

    /** True quando $value é um RG válido (ou CIN, com $cin), com ou sem máscara. */
    public static function isValidValue(string $value, ?string $uf = null, bool $cin = false): bool
    {
        return (new self($value, $uf, $cin))->isValid();
    }

    /** Tipo, estado e se os dígitos verificadores foram conferidos, ou null quando não é válido. */
    public static function infoValue(string $value, ?string $uf = null, bool $cin = false): ?RgInfo
    {
        return (new self($value, $uf, $cin))->info();
    }

    /** A CIN recebe a máscara do CPF; o RG volta sem separadores (não há máscara nacional). */
    public static function formatValue(string $value, ?string $uf = null, bool $cin = false): string
    {
        return (new self($value, $uf, $cin))->format();
    }

    /** Remove os separadores (a CIN fica só com dígitos; o RG mantém dígitos, letras e o resto). */
    public static function stripValue(string $value, ?string $uf = null, bool $cin = false): string
    {
        return (new self($value, $uf, $cin))->strip();
    }

    /**
     * Gera um número para dados de teste: um CPF quando $cin é true; senão, 9 dígitos
     * sorteados (o formato de um RG; nenhum dígito verificador estadual é calculado, já
     * que nenhum pôde ser confirmado).
     *
     * @param bool $cin Gera uma CIN (um CPF válido).
     * @param bool $formatted Quando true, a CIN vem com a máscara do CPF (000.000.000-00).
     */
    public static function generate(bool $cin = false, bool $formatted = false): string
    {
        return $cin ? Cpf::generate($formatted) : Random::randomDigits(9);
    }

    /**
     * Tipo, estado e se os dígitos verificadores foram conferidos, para um número válido;
     * null quando não é válido ou foi aceito só pela lista de permissão.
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
     * A CIN fica só com os dígitos do CPF. O RG perde os espaços em branco ASCII, pontos,
     * hífens e barras e tem as letras ASCII postas em maiúsculas; qualquer outro caractere é
     * mantido, para que a validação o aponte como invalid_format.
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

    /** O estado informado e o tipo de número ('rg' ou 'cin'). */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(uf: $this->uf, type: $this->cin ? 'cin' : 'rg');
    }

    /** A CIN recebe a máscara do CPF (000.000.000-00); o RG não tem máscara nacional. */
    protected function mask(string $stripped): string
    {
        return $this->cin ? Cpf::formatValue($stripped) : $stripped;
    }

    /** Dígitos, opcionalmente terminando em X, de 5 a 14 caracteres. */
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
