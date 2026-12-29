<?php

use App\Services\SectionPayloadNormalizer;

describe('SectionPayloadNormalizer', function () {
    it('returns flat arrays unchanged', function () {
        $payload = ['title' => 'Hello', 'subtitle' => 'World'];
        expect(SectionPayloadNormalizer::unwrap($payload))->toBe($payload);
    });

    it('unwraps a sole data array wrapper idempotently', function () {
        $wrapped = ['data' => ['heading' => 'Banner', 'items' => [1, 2, 3]]];

        $once = SectionPayloadNormalizer::unwrap($wrapped);
        $twice = SectionPayloadNormalizer::unwrap($once);

        expect($once)->toBe(['heading' => 'Banner', 'items' => [1, 2, 3]])
            ->and($twice)->toBe($once);
    });

    it('decodes and unwraps legacy JSON strings', function () {
        $json = json_encode(['data' => ['title' => 'Legacy']]);
        expect(SectionPayloadNormalizer::unwrap($json))->toBe(['title' => 'Legacy']);
    });

    it('returns malformed JSON strings untouched', function () {
        $broken = '{not valid json';
        expect(SectionPayloadNormalizer::unwrap($broken))->toBe($broken);
    });

    it('does not truncate multi-key payloads that contain a data key', function () {
        $payload = ['data' => ['item' => 1], 'title' => 'Keep me'];
        expect(SectionPayloadNormalizer::unwrap($payload))->toBe($payload)
            ->and(SectionPayloadNormalizer::isWrapper($payload))->toBeFalse();
    });

    it('returns scalars, null, and non-array data wrappers unchanged', function () {
        expect(SectionPayloadNormalizer::unwrap(null))->toBeNull();
        expect(SectionPayloadNormalizer::unwrap(42))->toBe(42);
        expect(SectionPayloadNormalizer::unwrap(['data' => 'scalar']))->toBe(['data' => 'scalar']);
        expect(SectionPayloadNormalizer::isWrapper(['data' => 'scalar']))->toBeFalse();
        expect(SectionPayloadNormalizer::isWrapper(['data' => []]))->toBeTrue();
    });
});
