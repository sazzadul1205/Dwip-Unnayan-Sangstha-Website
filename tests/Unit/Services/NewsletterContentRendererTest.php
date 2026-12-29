<?php

use App\Models\NewsletterSubscription;
use App\Services\NewsletterContentRenderer;

beforeEach(function () {
    $this->renderer = new NewsletterContentRenderer;
});

describe('NewsletterContentRenderer merge tags', function () {
    it('builds subscriber merge map with fallback when name is blank', function () {
        $named = NewsletterSubscription::factory()->make([
            'name' => 'Amina Rahman',
            'email' => 'amina@example.com',
        ]);
        $map = $this->renderer->mergeMap($named);

        expect($map['name'])->toBe('Amina Rahman')
            ->and($map['first_name'])->toBe('Amina')
            ->and($map['email'])->toBe('amina@example.com')
            ->and($map['year'])->toBe((string) now()->year);

        $unnamed = NewsletterSubscription::factory()->make([
            'name' => '   ',
            'email' => 'anon@example.com',
        ]);
        $anonMap = $this->renderer->mergeMap($unnamed);
        expect($anonMap['name'])->toBe('there')
            ->and($anonMap['first_name'])->toBe('there');
    });

    it('replaces merge tags with or without inner whitespace', function () {
        $out = $this->renderer->applyMergeTags(
            '<p>Hi {{name}} ({{ first_name }}), {{email}}</p>',
            ['name' => 'Tariq Hasan', 'first_name' => 'Tariq', 'email' => 'tariq@example.com']
        );

        expect($out)->toBe('<p>Hi Tariq Hasan (Tariq), tariq@example.com</p>');
    });
});

describe('NewsletterContentRenderer sanitization', function () {
    it('strips dangerous tags including their inner contents and HTML comments', function () {
        $dirty = '<p>Safe</p>'
            .'<script>alert("xss")</script>'
            .'<style>@import url(https://evil.test/x.css); body { display:none }</style>'
            .'<iframe src="https://evil.test">frame text</iframe>'
            .'<svg><script>alert(2)</script></svg>'
            .'<form action="/steal"><input name="pw"></form>'
            .'<object data="evil.swf">obj</object>'
            .'<!-- [if gte mso 9]><script>bad()</script><![endif] -->';

        $clean = $this->renderer->sanitize($dirty);

        expect($clean)->toContain('<p>Safe</p>')
            ->and($clean)->not->toContain('alert(')
            ->and($clean)->not->toContain('<script')
            ->and($clean)->not->toContain('<style')
            ->and($clean)->not->toContain('<iframe')
            ->and($clean)->not->toContain('<svg')
            ->and($clean)->not->toContain('<form')
            ->and($clean)->not->toContain('<object')
            ->and($clean)->not->toContain('frame text')
            ->and($clean)->not->toContain('<!--');
    });

    it('strips event handlers, framework bindings, and unsafe URL schemes', function () {
        $dirty = '<p onclick="evil()" x-data="{}" v-bind:title="x">Text</p>'
            .'<img src="x" onerror="evil()" onload="evil()" alt="pic">'
            .'<a href="javascript:alert(1)">js</a>'
            .'<a href="vbscript:msgbox(1)">vb</a>'
            .'<a href="java&#x09;script&#58;alert(1)">obf</a>'
            .'<a href="data:text/html,<script>alert(1)</script>">data</a>'
            .'<a href="https://dus.org.bd" target="_blank">Home</a>'
            .'<a href="mailto:info@dus.org.bd">Mail</a>'
            .'<a href="/jobs">Jobs</a>';

        $clean = $this->renderer->sanitize($dirty);

        expect($clean)->not->toContain('onclick')
            ->and($clean)->not->toContain('onerror')
            ->and($clean)->not->toContain('onload')
            ->and($clean)->not->toContain('x-data')
            ->and($clean)->not->toContain('v-bind')
            ->and($clean)->not->toContain('javascript:')
            ->and($clean)->not->toContain('vbscript:')
            ->and($clean)->not->toContain('data:text/html')
            ->and($clean)->toContain('href="https://dus.org.bd"')
            ->and($clean)->toContain('rel="noopener noreferrer"')
            ->and($clean)->toContain('href="mailto:info@dus.org.bd"')
            ->and($clean)->toContain('href="/jobs"');
    });

    it('strips dangerous inline CSS declarations while keeping safe styles', function () {
        $dirty = '<p style="color: #111; width: expression(alert(1)); behavior: url(evil.htc); -moz-binding: url(x); background: url(javascript:alert(1))">Hi</p>';
        $clean = $this->renderer->sanitize($dirty);

        expect($clean)->toContain('color: #111')
            ->and($clean)->not->toContain('expression(')
            ->and($clean)->not->toContain('behavior')
            ->and($clean)->not->toContain('-moz-binding')
            ->and($clean)->not->toContain('javascript:');
    });

    it('highlights unknown merge tokens after rendering', function () {
        $rendered = $this->renderer->render(
            '<p>Hello {{first_name}} {{mystery_tag}}</p>',
            ['first_name' => 'Rina']
        );

        expect($rendered)->toContain('Hello Rina')
            ->and($rendered)->toContain('background:#fff3cd')
            ->and($rendered)->toContain('{{mystery_tag}}');
    });
});

describe('NewsletterContentRenderer::analyse', function () {
    it('gives a high score to a well-formed newsletter and flags issues on poor drafts', function () {
        $good = $this->renderer->analyse(
            '<h1>Monthly Update</h1><img src="/a.png" alt="Banner"><a href="{{unsubscribe_url}}">Unsubscribe</a>',
            'DUS Monthly Impact Update',
            'Highlights from our coastal resilience programs.'
        );
        expect($good['score'])->toBe(100)
            ->and($good['issues'])->toBeEmpty()
            ->and($good['warnings'])->toBeEmpty();

        $bad = $this->renderer->analyse('<img src="/a.png"><p>Hi</p>', '', '');
        expect($bad['score'])->toBeLessThan(40)
            ->and($bad['issues'])->toHaveCount(2)
            ->and($bad['warnings'])->toHaveCount(2);
    });
});
