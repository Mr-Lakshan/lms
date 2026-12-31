<?php

namespace Tests\Unit;

use App\Ai\AiClient;
use App\Ai\SimilarityChecker;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

/** Plagiarism similarity, AI reply parsing and money formatting. */
class TextLogicTest extends TestCase
{
    public function test_similarity_words_are_normalised(): void
    {
        $this->assertSame(['hello', 'world', 'ünïcode', '42'], SimilarityChecker::words("<p>Hello, WORLD!</p>\n Ünïcode &amp; 42"));
        $this->assertFalse(SimilarityChecker::checkable('one two three'));
        $this->assertTrue(SimilarityChecker::checkable(str_repeat('word ', 15)));
    }

    public function test_similarity_percentages(): void
    {
        $base = 'the quick brown fox jumps over the lazy dog while the cat sleeps on the warm mat today';
        $this->assertSame(100, SimilarityChecker::bestMatch($base, [['text' => $base, 'label' => 'A']])['percent']);

        // Half copied, half new
        $half = 'the quick brown fox jumps over the lazy dog completely different words appear here now and then';
        $m = SimilarityChecker::bestMatch($half, [['text' => $base, 'label' => 'A'], ['text' => 'nothing alike at all in any way whatsoever my friend so long', 'label' => 'B']]);
        $this->assertSame('A', $m['label']);
        $this->assertGreaterThan(20, $m['percent']);
        $this->assertLessThan(60, $m['percent']);
        $this->assertSame(2, $m['compared']);

        // Short "others" are skipped from the count
        $this->assertSame(0, SimilarityChecker::bestMatch($base, [['text' => 'too short', 'label' => 'C']])['compared']);
    }

    public function test_ai_json_is_found_in_messy_replies(): void
    {
        $this->assertSame(['score' => 7], AiClient::decodeJson('{"score": 7}'));
        $this->assertSame(['score' => 7], AiClient::decodeJson("Sure!\n```json\n{\"score\": 7}\n```\nHope that helps"));
        $this->assertSame(['a' => ['b' => 1]], AiClient::decodeJson('x {"a": {"b": 1}} y'));
        $this->assertNull(AiClient::decodeJson('no json here'));
        $this->assertNull(AiClient::decodeJson('{broken'));
        $this->assertNull(AiClient::decodeJson('} backwards {'));
    }

    public function test_ai_providers_have_defaults(): void
    {
        foreach (array_keys(AiClient::PROVIDERS) as $p) {
            $this->assertNotSame('', AiClient::defaultModel($p));
            $this->assertNotSame($p, AiClient::label($p));
        }
        $this->expectException(\App\Ai\AiException::class);
        new AiClient('unknown', 'k', 'm');
    }

    public function test_money(): void
    {
        $this->assertSame('₹1,180', Money::format(1180, 'INR'));
        $this->assertSame('₹1,180.50', Money::format(1180.5, 'INR'));
        $this->assertSame('$0', Money::format(0, 'USD'));
        $this->assertSame(118000, Money::minor(1180));
        $this->assertSame(1999, Money::minor('19.99'));
        $this->assertSame(1, Money::minor(0.005 + 0.004)); // rounds, no float drift
        $this->assertSame('€', Money::symbol('EUR'));
    }
}
