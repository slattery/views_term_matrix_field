<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\Core\Render\RenderContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the matrix column field.
 */
#[Group('views_term_matrix_field')]
#[RunTestsInSeparateProcesses]
class TermMatrixFieldTest extends TermMatrixTestBase {

  /**
   * Tests the matrix column.
   */
  #[DataProvider('providerField')]
  public function testField(array $options, array $expected): void {
    $options['target_term_identifier'] = $this->uuid($options['target_term_identifier']);
    $view = $this->createView($options);
    $this->getTitles($view);

    $actual = [];
    $renderer = $this->container->get('renderer');
    foreach ($view->result as $row) {
      $actual[$row->_entity->label()] = $renderer->executeInRenderContext(
        new RenderContext(),
        fn () => (string) $view->field['top_level_term_status']->advancedRender($row),
      );
    }
    $this->assertEquals($expected, array_intersect_key($actual, $expected));
    $this->assertCount(8, $actual);
  }

  /**
   * Provides field options and the expected output for some of the rows.
   */
  public static function providerField(): array {
    return [
      'checkmark' => [
        ['target_term_identifier' => 'Mammals'],
        [
          'Mammal page' => '✔',
          'Terrier page' => '✔',
          'Two dogs page' => '✔',
          'Bat page' => '✔',
          'Bird page' => '-',
          'Untagged page' => '-',
          'No field' => '-',
        ],
      ],
      'count' => [
        ['target_term_identifier' => 'Mammals', 'display_mode' => 'count'],
        [
          'Mammal page' => '1',
          'Two dogs page' => '2',
          'Bird page' => '0',
          'Untagged page' => '0',
          'No field' => '0',
        ],
      ],
      'second parent' => [
        ['target_term_identifier' => 'Flyers'],
        ['Bat page' => '✔', 'Mammal page' => '-'],
      ],
      'other vocabulary' => [
        ['target_term_identifier' => 'Trees'],
        ['Mammal page' => '-'],
      ],
      // Only first-level terms can match.
      'term below the first level' => [
        ['target_term_identifier' => 'Dogs'],
        ['Terrier page' => '-'],
      ],
      'unknown term' => [
        ['target_term_identifier' => 'missing'],
        ['Mammal page' => '-'],
      ],
      'no term' => [
        ['target_term_identifier' => '', 'display_mode' => 'count'],
        ['Mammal page' => '0'],
      ],
      'unknown field name' => [
        [
          'target_term_identifier' => 'Mammals',
          'taxonomy_field_name' => 'field_missing',
        ],
        ['Mammal page' => '-'],
      ],
      'spaces around the field name' => [
        [
          'target_term_identifier' => 'Mammals',
          'taxonomy_field_name' => ' field_topics ',
        ],
        ['Mammal page' => '✔'],
      ],
    ];
  }

  /**
   * Tests that the column can't be sorted by clicking its header.
   */
  public function testFieldIsNotClickSortable(): void {
    $view = $this->createView([]);
    $view->setDisplay();
    $view->initHandlers();
    $this->assertFalse($view->field['top_level_term_status']->clickSortable());
  }

}
