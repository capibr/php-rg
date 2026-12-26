<?php

declare(strict_types=1);

use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Rg\Rg;
use Capibr\Rg\RgInfo;

/*
 * Paridade entre linguagens: spec/rg.json, na raiz do repositório, é lido por este
 * arquivo, por packages/js/rg/tests/parity.test.ts e pelos testes de paridade de Python
 * e Java. Inclua ou altere casos só nesse JSON.
 */

/**
 * Sobe a partir de $start até o spec/$file mais próximo, para o teste funcionar em
 * qualquer cópia do pacote (o Infection o roda a partir de um diretório temporário).
 */
function rgSpecPath(string $start, string $file): string
{
    $dir = $start;
    while (!is_file($dir . '/spec/' . $file)) {
        $parent = dirname($dir);
        if ($parent === $dir) {
            throw new RuntimeException("spec/{$file} not found above {$start}");
        }
        $dir = $parent;
    }

    return $dir . '/spec/' . $file;
}

/**
 * @var array{
 *     document: string,
 *     cases: list<array{
 *         input: string,
 *         uf?: string,
 *         cin?: bool,
 *         valid: bool,
 *         reason?: string,
 *         normalized: string,
 *         formatted: string,
 *         info?: array{type: 'rg'|'cin', uf: string|null, checked: bool},
 *     }>,
 * } $spec
 */
$spec = json_decode((string) file_get_contents(rgSpecPath(__DIR__, 'rg.json')), true, 512, JSON_THROW_ON_ERROR);

describe('Parity: spec/rg.json, same answers in PHP and TypeScript', function () use ($spec) {
    it('is the RG spec', function () use ($spec) {
        expect($spec['document'])->toBe('rg')
            ->and($spec['cases'])->not->toBeEmpty();
    });

    foreach ($spec['cases'] as $i => $case) {
        $uf = $case['uf'] ?? null;
        $cin = $case['cin'] ?? false;
        $verb = $case['valid'] ? 'accepts' : 'rejects';
        $name = sprintf(
            'case %d %s %s (%s)',
            $i,
            $verb,
            json_encode($case['input'], JSON_THROW_ON_ERROR),
            json_encode(['uf' => $uf, 'cin' => $cin], JSON_THROW_ON_ERROR),
        );

        it($name, function () use ($case, $uf, $cin) {
            $result = Rg::validateValue($case['input'], $uf, $cin);
            $info = array_key_exists('info', $case) ? new RgInfo(...$case['info']) : null;
            $meta = $info === null ? null : new DocumentMeta(uf: $info->uf, type: $info->type);

            expect($result->valid)->toBe($case['valid'])
                ->and($result->reason?->value)->toBe($case['reason'] ?? null)
                ->and($result->normalized)->toBe($case['normalized'])
                ->and(Rg::stripValue($case['input'], $uf, $cin))->toBe($case['normalized'])
                ->and(Rg::formatValue($case['input'], $uf, $cin))->toBe($case['formatted'])
                ->and(Rg::infoValue($case['input'], $uf, $cin))->toEqual($info)
                ->and($result->meta)->toEqual($meta);
        });
    }
});
