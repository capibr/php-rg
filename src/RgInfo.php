<?php

declare(strict_types=1);

namespace Capibr\Rg;

/**
 * O que é um número válido e se seus dígitos verificadores foram conferidos.
 *
 * Espelha o formato `RgInfo` do TypeScript, para paridade.
 *
 * @api
 */
final readonly class RgInfo
{
    /**
     * @param 'rg'|'cin' $type 'cin' para a Carteira de Identidade Nacional (número de CPF); 'rg' nos demais casos.
     * @param string|null $uf O estado informado em $uf, ou null.
     * @param bool $checked True quando os dígitos verificadores foram conferidos (a CIN, pela regra do CPF).
     *                      False para o RG: nenhum estado publica uma regra de dígito verificador que
     *                      pudesse ser confirmada em fonte oficial, então só o formato é verificado.
     */
    public function __construct(
        public string $type,
        public ?string $uf,
        public bool $checked,
    ) {
    }
}
