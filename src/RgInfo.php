<?php

declare(strict_types=1);

namespace Capibr\Rg;

/**
 * What a valid number is, and whether its check digits were verified.
 *
 * Mirrors the TypeScript `RgInfo` shape for parity.
 *
 * @api
 */
final readonly class RgInfo
{
    /**
     * @param 'rg'|'cin' $type 'cin' for a Carteira de Identidade Nacional (CPF number), 'rg' otherwise.
     * @param string|null $uf The state passed as $uf, or null.
     * @param bool $checked True when check digits were verified (a CIN, through the CPF rule).
     *                      False for an RG: no state publishes a check-digit rule that could be
     *                      confirmed in an official source, so only the shape is checked.
     */
    public function __construct(
        public string $type,
        public ?string $uf,
        public bool $checked,
    ) {
    }
}
