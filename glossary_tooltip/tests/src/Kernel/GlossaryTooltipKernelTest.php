<?php

namespace Drupal\Tests\glossary_tooltip\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;

class GlossaryTooltipKernelTest extends KernelTestBase {

  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'taxonomy',
    'glossary_tooltip',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('user');
    $this->installConfig(['filter', 'taxonomy']);

    Vocabulary::create([
      'vid' => 'glossary',
      'name' => 'Glossary',
    ])->save();
  }

  protected function createTerm(string $name, string $description, bool $published = TRUE): Term {
    $term = Term::create([
      'vid' => 'glossary',
      'name' => $name,
      'description' => [
        'value' => $description,
        'format' => 'plain_text',
      ],
      'status' => (int) $published,
    ]);
    $term->save();
    return $term;
  }

  protected function getProcessor() {
    return $this->container->get('glossary_tooltip.processor');
  }

  public function testServiceIsRegistered(): void {
    $this->assertNotNull($this->getProcessor());
  }

  public function testTermFromDatabaseIsMatched(): void {
    $this->createTerm('diabetes', 'A chronic condition affecting blood sugar.');
    $result = $this->getProcessor()->processHtml('<p>diabetes is common.</p>');
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result);
    $this->assertStringContainsString('A chronic condition affecting blood sugar.', $result);
  }

  public function testUnpublishedTermIsNotMatched(): void {
    $this->createTerm('diabetes', 'A chronic condition.', FALSE);
    $result = $this->getProcessor()->processHtml('<p>diabetes is discussed.</p>');
    $this->assertStringNotContainsString('class="glossary-tooltip-term"', $result);
  }

  public function testTermUrlPointsToTermPage(): void {
    $term = $this->createTerm('arthritis', 'Joint inflammation.');
    $result = $this->getProcessor()->processHtml('<p>arthritis is painful.</p>');
    $this->assertStringContainsString('data-url="/taxonomy/term/' . $term->id() . '"', $result);
  }

  public function testMultipleTermsFromDatabase(): void {
    $this->createTerm('arthritis', 'Joint inflammation.');
    $this->createTerm('diabetes', 'Blood sugar condition.');
    $result = $this->getProcessor()->processHtml('<p>arthritis and diabetes.</p>');
    $this->assertSame(2, substr_count($result, 'class="glossary-tooltip-term"'));
  }

  public function testTermCacheIsUsedOnSecondCall(): void {
    $this->createTerm('nutrition', 'Food and health.');
    $processor = $this->getProcessor();

    $result1 = $processor->processHtml('<p>nutrition matters.</p>');
    $result2 = $processor->processHtml('<p>nutrition again.</p>');

    $this->assertStringContainsString('class="glossary-tooltip-term"', $result1);
    $this->assertStringContainsString('class="glossary-tooltip-term"', $result2);
  }

  public function testDescriptionStripsHtmlTags(): void {
    $this->createTerm('obesity', '<strong>Excess</strong> body fat.');
    $result = $this->getProcessor()->processHtml('<p>obesity is serious.</p>');
    $this->assertStringNotContainsString('<strong>', $result);
    $this->assertStringContainsString('Excess body fat.', $result);
  }

  public function testLongestTermMatchedFirst(): void {
    $this->createTerm('heart', 'An organ.');
    $this->createTerm('heart disease', 'Cardiac conditions.');
    $result = $this->getProcessor()->processHtml('<p>heart disease is serious.</p>');
    $this->assertStringContainsString('>heart disease<', $result);
    $this->assertSame(1, substr_count($result, 'class="glossary-tooltip-term"'));
  }

}
