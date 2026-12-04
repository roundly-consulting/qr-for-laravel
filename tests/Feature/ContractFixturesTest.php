<?php

declare(strict_types=1);

use RoundlyConsulting\Qr\Tests\Contract\ContractFixtures;

// The Rust twin's wire contracts: what PHP produces today must equal the committed file,
// byte for byte. QR_REGENERATE_CONTRACT=1 rewrites them after a deliberate change.
it('pins the contract fixture', function (string $name): void {
    $actual = ContractFixtures::encode(ContractFixtures::builders()[$name]());
    $path = ContractFixtures::path($name);

    if (getenv('QR_REGENERATE_CONTRACT') === '1') {
        file_put_contents($path, $actual);
    }

    expect(file_exists($path))->toBeTrue("Missing contract fixture [{$name}]")
        ->and(file_get_contents($path))->toBe($actual);
})->with(array_keys(ContractFixtures::builders()));
