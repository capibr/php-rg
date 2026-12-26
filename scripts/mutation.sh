#!/usr/bin/env bash
# scripts/mutation.sh: roda os testes de mutação do Infection com a cobertura do Pest.
#
# O Pest usa um namespace interno P\ nos FQNs das classes de teste do XML de cobertura,
# mas o relatório JUnit usa o namespace Tests\ tirado do arquivo. Este script corrige o
# XML do JUnit antes de passá-lo ao Infection, para que os dois formatos batam e o
# Infection consiga ligar cada arquivo de código aos seus testes.

set -euo pipefail

COVERAGE_DIR="build/coverage"
INFECTION_DIR="build/infection"

mkdir -p "$COVERAGE_DIR" "$INFECTION_DIR"

echo "==> Generating Pest coverage..."
php -d pcov.enabled=1 vendor/bin/pest \
    --coverage-xml="$COVERAGE_DIR/coverage-xml" \
    --log-junit="$COVERAGE_DIR/junit.xml"

echo "==> Patching JUnit class names for Infection compatibility..."
sed -E \
    's/class="Tests\\/class="P\\Tests\\/g;
     s/classname="Tests\./classname="P.Tests./g' \
    "$COVERAGE_DIR/junit.xml" \
    > "$COVERAGE_DIR/junit-patched.xml"

cp "$COVERAGE_DIR/junit-patched.xml" "$COVERAGE_DIR/junit.xml"

echo "==> Running Infection..."
exec php vendor/bin/infection \
    --min-msi=100 \
    --min-covered-msi=100 \
    --threads=max \
    --only-covering-test-cases \
    --show-mutations \
    --coverage="$COVERAGE_DIR" \
    --skip-initial-tests \
    "$@"
