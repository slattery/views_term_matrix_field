<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\ViewExecutable;

/**
 * Base class with the terms, content and views for the matrix tests.
 */
abstract class TermMatrixTestBase extends KernelTestBase {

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

}
