<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Render\RenderContext;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the matrix column field and the matrix row filter.
 */
#[Group('views_term_matrix_field')]
#[RunTestsInSeparateProcesses]
class TermMatrixTest extends KernelTestBase {

  use EntityReferenceFieldCreationTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'path_alias',
    'taxonomy',
    'views',
    'views_term_matrix_field',
  ];

  /**
   * The test terms, keyed by name.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected array $terms = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['filter', 'node', 'views']);
    $this->setUpCurrentUser([], ['access content']);

    Vocabulary::create(['vid' => 'animals', 'name' => 'Animals'])->save();
    Vocabulary::create(['vid' => 'plants', 'name' => 'Plants'])->save();

    // Mammals > Dogs > Terriers, Birds, Trees. Bats are mammals and flyers.
    $this->createTerm('Mammals', 'animals');
    $this->createTerm('Dogs', 'animals', ['Mammals']);
    $this->createTerm('Terriers', 'animals', ['Dogs']);
    $this->createTerm('Birds', 'animals');
    $this->createTerm('Flyers', 'animals');
    $this->createTerm('Bats', 'animals', ['Mammals', 'Flyers']);
    $this->createTerm('Trees', 'plants');

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    NodeType::create(['type' => 'plain', 'name' => 'Plain'])->save();
    $this->createEntityReferenceField('node', 'page', 'field_topics', 'Topics', 'taxonomy_term', 'default', [], -1);

    $this->createNode('Mammal page', ['Mammals']);
    $this->createNode('Terrier page', ['Terriers']);
    $this->createNode('Two dogs page', ['Dogs', 'Terriers', 'Birds']);
    $this->createNode('Bat page', ['Bats']);
    $this->createNode('Bird page', ['Birds']);
    $this->createNode('Untagged page', []);
    $this->createNode('Unpublished page', ['Dogs'], ['status' => 0]);
    Node::create(['type' => 'plain', 'title' => 'No field'])->save();
  }

  /**
   * Creates a term and stores it under its name.
   */
  protected function createTerm(string $name, string $vid, array $parents = []): void {
    $term = Term::create([
      'name' => $name,
      'vid' => $vid,
      'parent' => array_map(fn ($parent) => $this->terms[$parent]->id(), $parents) ?: 0,
    ]);
    $term->save();
    $this->terms[$name] = $term;
  }

  /**
   * Creates a page tagged with the named terms.
   */
  protected function createNode(string $title, array $terms, array $values = []): void {
    Node::create($values + [
      'type' => 'page',
      'title' => $title,
      'field_topics' => array_map(fn ($term) => $this->terms[$term]->id(), $terms),
    ])->save();
  }

  /**
   * Returns a test term's UUID, or the name itself if there is no such term.
   */
  protected function uuid(string $name): string {
    return isset($this->terms[$name]) ? $this->terms[$name]->uuid() : $name;
  }

  /**
   * Builds an unsaved view of content.
   *
   * @param array|null $field
   *   Options for the matrix field, or NULL to leave it out.
   * @param array|null $filter
   *   Options for the matrix filter, or NULL to leave it out.
   * @param array $filters
   *   Other filters.
   */
  protected function createView(?array $field, ?array $filter = NULL, array $filters = []): ViewExecutable {
    $view = View::create([
      'id' => 'test_matrix',
      'label' => 'Test matrix',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
    ]);
    $display = &$view->getDisplay('default');
    if ($field !== NULL) {
      $display['display_options']['fields']['top_level_term_status'] = $field + [
        'id' => 'top_level_term_status',
        'table' => 'node_field_data',
        'field' => 'top_level_term_status',
        'plugin_id' => 'top_level_term_status',
        'vocabulary' => 'animals',
        'taxonomy_field_name' => 'field_topics',
      ];
    }
    if ($filter !== NULL) {
      $filters['top_level_term_filter'] = $filter + [
        'id' => 'top_level_term_filter',
        'table' => 'node_field_data',
        'field' => 'top_level_term_filter',
        'plugin_id' => 'top_level_term_filter',
        'vocabulary' => 'animals',
        'taxonomy_field_name' => 'field_topics',
      ];
    }
    $display['display_options']['filters'] = $filters;
    return $view->getExecutable();
  }

  /**
   * Builds the value of the matrix filter from term names.
   */
  protected function filterValue(array $names): array {
    $uuids = array_map($this->uuid(...), $names);
    return array_combine($uuids, $uuids);
  }

  /**
   * Runs the view and returns the titles it lists, sorted, one per row.
   */
  protected function getTitles(ViewExecutable $view): array {
    $view->setDisplay();
    $view->preExecute();
    $view->execute();
    $this->assertEmpty($view->build_info['fail'] ?? FALSE);
    $titles = array_map(static fn ($row) => $row->_entity->label(), $view->result);
    sort($titles);
    return $titles;
  }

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
   * Tests that the options can be saved and match their config schema.
   */
  public function testSavedOptions(): void {
    $view = $this->createView(
      ['target_term_identifier' => $this->uuid('Mammals'), 'display_mode' => 'count'],
      ['value' => $this->filterValue(['Mammals'])],
    );
    // Saving fails if an option has no schema.
    $view->storage->save();

    $display = $this->config('views.view.test_matrix')->get('display.default.display_options');
    $field = $display['fields']['top_level_term_status'];
    $this->assertSame($this->uuid('Mammals'), $field['target_term_identifier']);
    $this->assertSame('count', $field['display_mode']);
    $filter = $display['filters']['top_level_term_filter'];
    $this->assertSame('field_topics', $filter['taxonomy_field_name']);
    $this->assertSame($this->filterValue(['Mammals']), $filter['value']);
  }

  /**
   * Tests the options forms.
   */
  public function testOptionsForms(): void {
    $view = $this->createView([], []);
    $view->setDisplay();
    $view->initHandlers();
    $first_level = array_map($this->uuid(...), ['Birds', 'Flyers', 'Mammals']);

    $form = [];
    $view->field['top_level_term_status']->buildOptionsForm($form, new FormState());
    $this->assertSame(['', 'animals', 'plants'], array_keys($form['vocabulary']['#options']));
    $this->assertSame('animals', $form['vocabulary']['#default_value']);
    $this->assertSame(['', ...$first_level], array_keys($form['target_term_identifier']['#options']));
    $this->assertSame('boolean', $form['display_mode']['#default_value']);

    $form = [];
    $view->filter['top_level_term_filter']->buildOptionsForm($form, new FormState());
    $this->assertSame(['', 'animals', 'plants'], array_keys($form['vocabulary']['#options']));
    $this->assertSame(['all', ...$first_level], array_keys($form['value']['#options']));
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
