<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the matrix row filter.
 */
#[Group('views_term_matrix_field')]
#[RunTestsInSeparateProcesses]
class TermMatrixFilterTest extends TermMatrixTestBase {

  /**
   * Tests which rows the filter keeps.
   */
  #[DataProvider('providerFilter')]
  public function testFilter(array $terms, array $options, array $expected): void {
    $view = $this->createView(NULL, $options + ['value' => $this->filterValue($terms)]);
    $this->assertSame($expected, $this->getTitles($view));
  }

  /**
   * Provides the selected terms, filter options and the expected titles.
   */
  public static function providerFilter(): array {
    $all = [
      'Bat page',
      'Bird page',
      'Mammal page',
      'No field',
      'Terrier page',
      'Two dogs page',
      'Unpublished page',
      'Untagged page',
    ];
    return [
      // "Two dogs page" matches twice but is listed once.
      'one term' => [
        ['Mammals'],
        [],
        ['Bat page', 'Mammal page', 'Terrier page', 'Two dogs page', 'Unpublished page'],
      ],
      'second parent' => [['Flyers'], [], ['Bat page']],
      'two terms' => [
        ['Birds', 'Flyers'],
        [],
        ['Bat page', 'Bird page', 'Two dogs page'],
      ],
      'spaces around the field name' => [
        ['Flyers'],
        ['taxonomy_field_name' => ' field_topics '],
        ['Bat page'],
      ],
      'no term selected' => [[], [], $all],
      // A deleted term turns the filter off.
      'unknown term' => [['missing'], [], $all],
    ];
  }

  /**
   * Tests that "Is not one of" lists the rows that don't match.
   */
  public function testFilterNotIn(): void {
    $view = $this->createView(NULL, [
      'operator' => 'not in',
      'value' => $this->filterValue(['Mammals']),
    ]);
    $this->assertSame(['Bird page', 'No field', 'Untagged page'], $this->getTitles($view));
  }

  /**
   * Tests the filter together with other filters on the same view.
   */
  public function testFilterWithOtherFilters(): void {
    $view = $this->createView(NULL, ['value' => $this->filterValue(['Mammals'])], [
      'status' => [
        'id' => 'status',
        'table' => 'node_field_data',
        'field' => 'status',
        'plugin_id' => 'boolean',
        'value' => '1',
      ],
      'type' => [
        'id' => 'type',
        'table' => 'node_field_data',
        'field' => 'type',
        'plugin_id' => 'bundle',
        'value' => ['page' => 'page'],
      ],
    ]);
    $this->assertSame(['Bat page', 'Mammal page', 'Terrier page', 'Two dogs page'], $this->getTitles($view));
  }

  /**
   * Tests the filter on content reached through a relationship.
   */
  public function testFilterWithRelationship(): void {
    $this->createEntityReferenceField('node', 'plain', 'field_related', 'Related', 'node');
    foreach (['Terrier page', 'Bird page'] as $title) {
      $related = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => $title]);
      Node::create([
        'type' => 'plain',
        'title' => "Links to $title",
        'field_related' => reset($related),
      ])->save();
    }
    $view = $this->createView(NULL, [
      'relationship' => 'field_related',
      'value' => $this->filterValue(['Mammals']),
    ]);
    $display = &$view->storage->getDisplay('default');
    $display['display_options']['relationships']['field_related'] = [
      'id' => 'field_related',
      'table' => 'node__field_related',
      'field' => 'field_related',
      'plugin_id' => 'standard',
      'required' => TRUE,
    ];
    $this->assertSame(['Links to Terrier page'], $this->getTitles($view));
  }

}
