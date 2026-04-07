<?php

namespace Drupal\Tests\glossary_tooltip\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\glossary_tooltip\GlossaryTooltipProcessor;
use PHPUnit\Framework\TestCase;

class GlossaryTooltipProcessorTest extends TestCase {

  protected function makeProcessor(array $terms = []): GlossaryTooltipProcessor {
    $termEntities = array_map(function (array $data): object {
      $tid = $data['tid'];
      $name = $data['name'];
      $description = $data['description'] ?? '';

      return new class($tid, $name, $description) {
        public function __construct(
          private int $tid,
          private string $name,
          private string $description
        ) {}

        public function id(): int { return $this->tid; }
        public function getName(): string { return $this->name; }
        public function getDescription(): ?string { return $this->description; }

        public function toUrl(): object {
          $tid = $this->tid;
          return new class($tid) {
            public function __construct(private int $tid) {}
            public function toString(): string { return '/glossary/' . $this->tid; }
          };
        }
      };
    }, $terms);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadByProperties')->willReturn($termEntities);

    $etm = $this->createMock(EntityTypeManagerInterface::class);
    $etm->method('getStorage')->willReturn($storage);

    return new GlossaryTooltipProcessor($etm);
  }

  public function testReturnsOriginalHtmlWhenNoTerms(): void {
    $processor = $this->makeProcessor([]);
    $html = '<p>Some content about diabetes.</p>';
    $this->assertSame($html, $processor->processHtml($html));
  }

  public function testEmptyHtmlReturnsEmpty(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $this->assertSame('', $processor->processHtml(''));
  }

  public function testSingleTermIsWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<p>Diabetes is common.</p>');
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result);
    $this->assertStringContainsString('data-tid="1"', $result);
    $this->assertStringContainsString('data-description="A chronic condition."', $result);
    $this->assertStringContainsString('data-url="/glossary/1"', $result);
  }

  public function testTermTextPreservedAsCased(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'Diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<p>diabetes is common.</p>');
    $this->assertStringContainsString('>diabetes<', $result);
  }

  public function testCaseInsensitiveMatch(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'Arthritis', 'description' => 'Joint inflammation.'],
    ]);
    $result = $processor->processHtml('<p>arthritis and ARTHRITIS both match.</p>');
    $this->assertSame(2, substr_count($result, 'class="glossary-tooltip-term"'));
  }

  public function testMultiWordTermMatchedAsPhrase(): void {
    $processor = $this->makeProcessor([
      ['tid' => 2, 'name' => 'heart disease', 'description' => 'Cardiac conditions.'],
    ]);
    $result = $processor->processHtml('<p>He has heart disease and needs care.</p>');
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result);
    $this->assertStringContainsString('>heart disease<', $result);
  }

  public function testTermInsideLinkIsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<p>See <a href="/about">diabetes</a> page.</p>');
    $this->assertStringNotContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testTermInsideScriptIsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<script>var x = "diabetes";</script>');
    $this->assertStringNotContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testTermInsideStyleIsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<style>.diabetes { color: red; }</style>');
    $this->assertStringNotContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testTermInsideH1IsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<h1>About diabetes</h1><p>diabetes occurs often.</p>');
    $this->assertSame(1, substr_count($result, 'class="glossary-tooltip-term"'));
  }

  public function testTermInsideH2IsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<h2>Diabetes</h2><p>Diabetes occurs often.</p>');
    $this->assertSame(1, substr_count($result, 'class="glossary-tooltip-term"'));
  }

  public function testTermInsideH3IsNotWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<h3>Diabetes</h3><p>Diabetes occurs often.</p>');
    $this->assertSame(1, substr_count($result, 'class="glossary-tooltip-term"'));
  }

  public function testAlreadyWrappedTermIsNotDoubleWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $html = '<p><span class="glossary-tooltip-term" data-tid="1">diabetes</span> and diabetes again.</p>';
    $result = $processor->processHtml($html);
    $this->assertSame(2, substr_count($result, 'class="glossary-tooltip-term"'));
    $this->assertSame(2, substr_count($result, '<span'));
  }

  public function testLongerTermMatchedOverShorterOverlap(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'heart', 'description' => 'Organ.'],
      ['tid' => 2, 'name' => 'heart disease', 'description' => 'Cardiac conditions.'],
    ]);
    $result = $processor->processHtml('<p>He has heart disease.</p>');
    $this->assertStringContainsString('data-tid="2"', $result);
  }

  public function testHtmlEntitiesInDescriptionAreNotDoubleEncoded(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A condition affecting "blood sugar" & insulin.'],
    ]);
    $result = $processor->processHtml('<p>diabetes is discussed.</p>');
    $this->assertStringNotContainsString('&amp;amp;', $result);
    $this->assertStringNotContainsString('&amp;quot;', $result);
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testPartialWordIsNotMatched(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'art', 'description' => 'Creative work.'],
    ]);
    $result = $processor->processHtml('<p>arthritis affects joints.</p>');
    $this->assertStringNotContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testAriaAttributesPresent(): void {
    $processor = $this->makeProcessor([
      ['tid' => 42, 'name' => 'nutrition', 'description' => 'Food and health.'],
    ]);
    $result = $processor->processHtml('<p>nutrition matters.</p>');
    $this->assertStringContainsString('role="button"', $result);
    $this->assertStringContainsString('tabindex="0"', $result);
    $this->assertStringContainsString('aria-describedby="glossary-tooltip-42"', $result);
  }

  public function testDataTermAttributePresent(): void {
    $processor = $this->makeProcessor([
      ['tid' => 5, 'name' => 'Obesity', 'description' => 'Excess body fat.'],
    ]);
    $result = $processor->processHtml('<p>Obesity is a concern.</p>');
    $this->assertStringContainsString('data-term="Obesity"', $result);
  }

  public function testOutputIsValidHtmlStructure(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'diabetes', 'description' => 'A chronic condition.'],
    ]);
    $result = $processor->processHtml('<p>About <strong>diabetes</strong> treatment.</p>');
    $this->assertStringContainsString('<p>', $result);
    $this->assertStringContainsString('</p>', $result);
    $this->assertStringContainsString('<strong>', $result);
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testTrustedCallbacksReturnsProcessHtml(): void {
    $this->assertContains('processHtml', GlossaryTooltipProcessor::trustedCallbacks());
  }

  public function testHtmlWithMultipleTermsAllWrapped(): void {
    $processor = $this->makeProcessor([
      ['tid' => 1, 'name' => 'arthritis', 'description' => 'Joint inflammation.'],
      ['tid' => 2, 'name' => 'diabetes', 'description' => 'Blood sugar condition.'],
      ['tid' => 3, 'name' => 'obesity', 'description' => 'Excess body fat.'],
    ]);
    $result = $processor->processHtml('<p>arthritis, diabetes, and obesity are related.</p>');
    $this->assertSame(3, substr_count($result, 'class="glossary-tooltip-term"'));
  }

}
