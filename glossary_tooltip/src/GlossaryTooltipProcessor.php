<?php

namespace Drupal\glossary_tooltip;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Security\TrustedCallbackInterface;

class GlossaryTooltipProcessor implements TrustedCallbackInterface {

  protected EntityTypeManagerInterface $entityTypeManager;
  protected ?array $termsCache = NULL;

  public static function trustedCallbacks(): array {
    return ['processHtml'];
  }

  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  public function processHtml(string $html): string {
    $terms = $this->loadGlossaryTerms();
    if (empty($terms)) {
      return $html;
    }

    $patterns = array_map(
      static fn(array $term): string => preg_quote($term['name'], '/'),
      $terms
    );
    $combined = '/\b(' . implode('|', $patterns) . ')\b/iu';

    $termMap = [];
    foreach ($terms as $term) {
      $termMap[mb_strtolower($term['name'])] = $term;
    }

    $dom = new \DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(TRUE);
    $dom->loadHTML(
      '<?xml encoding="UTF-8"><div id="gt-root">' . $html . '</div>',
      LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    $xpath = new \DOMXPath($dom);

    $query = '//text()[' .
      'not(ancestor::script) and ' .
      'not(ancestor::style) and ' .
      'not(ancestor::a) and ' .
      'not(ancestor::h1) and ' .
      'not(ancestor::h2) and ' .
      'not(ancestor::h3) and ' .
      'not(ancestor::span[contains(@class,"glossary-tooltip-term")])]';

    $textNodes = [];
    foreach ($xpath->query($query) as $node) {
      $textNodes[] = $node;
    }

    foreach ($textNodes as $textNode) {
      $this->replaceTermsInTextNode($dom, $textNode, $combined, $termMap);
    }

    $wrapper = $xpath->query('//div[@id="gt-root"]')->item(0);
    if (!$wrapper) {
      return $html;
    }

    $result = '';
    foreach ($wrapper->childNodes as $child) {
      $result .= $dom->saveHTML($child);
    }

    return $result;
  }

  protected function replaceTermsInTextNode(\DOMDocument $dom, \DOMText $textNode, string $combined, array $termMap): void {
    $text = $textNode->nodeValue;
    $parent = $textNode->parentNode;

    if (!$parent || trim($text) === '') {
      return;
    }

    if (!preg_match($combined, $text)) {
      return;
    }

    $parts = preg_split($combined, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (count($parts) <= 1) {
      return;
    }

    $fragment = $dom->createDocumentFragment();

    foreach ($parts as $index => $part) {
      if ($part === '') {
        continue;
      }

      if ($index % 2 === 0) {
        $fragment->appendChild($dom->createTextNode($part));
      }
      else {
        $termData = $termMap[mb_strtolower($part)] ?? NULL;
        if ($termData) {
          $span = $dom->createElement('span');
          $span->setAttribute('class', 'glossary-tooltip-term');
          $span->setAttribute('tabindex', '0');
          $span->setAttribute('role', 'button');
          $span->setAttribute('spellcheck', 'false');
          $span->setAttribute('aria-describedby', 'glossary-tooltip-' . $termData['tid']);
          $span->setAttribute('data-tid', $termData['tid']);
          $span->setAttribute('data-description', $termData['description']);
          $span->setAttribute('data-url', $termData['url']);
          $span->setAttribute('data-term', $termData['name']);
          $span->appendChild($dom->createTextNode($part));
          $fragment->appendChild($span);
        }
        else {
          $fragment->appendChild($dom->createTextNode($part));
        }
      }
    }

    $parent->replaceChild($fragment, $textNode);
  }

  protected function loadGlossaryTerms(): array {
    if ($this->termsCache !== NULL) {
      return $this->termsCache;
    }

    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $entities = $storage->loadByProperties([
      'vid' => 'glossary',
      'status' => 1,
    ]);

    if (empty($entities)) {
      $this->termsCache = [];
      return [];
    }

    $result = [];
    foreach ($entities as $term) {
      $result[] = [
        'tid' => (int) $term->id(),
        'name' => $term->getName(),
        'description' => strip_tags($term->getDescription() ?? ''),
        'url' => $term->toUrl()->toString(),
      ];
    }

    usort($result, static fn(array $a, array $b): int => mb_strlen($b['name']) <=> mb_strlen($a['name']));

    $this->termsCache = $result;
    return $result;
  }

}
