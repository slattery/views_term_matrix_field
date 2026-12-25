<?php

namespace Drupal\views_term_matrix_field\Plugin\views\filter;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\InOperator;
use Drupal\views_term_matrix_field\TopLevelTermTrait;

/**
 * Filters nodes by top-level term.
 *
 * Matches nodes tagged with a chosen top-level term or any of its descendants.
 *
 * @ingroup views_filter_handlers
 */
#[ViewsFilter('top_level_term_filter')]
class TopLevelTermFilter extends InOperator {

  use TopLevelTermTrait;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['vocabulary'] = ['default' => ''];
    $options['taxonomy_field_name'] = ['default' => 'field_your_taxonomy_field'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    // Nested #ajax elements inside Views UI's own config-form AJAX dialog
    // are unreliable across Drupal core versions (see drupal.org/i/2852299),
    // so this deliberately does NOT try to live-update the value checkboxes.
    // Save once after picking a vocabulary; the checkboxes below will be
    // populated with that vocabulary's terms on the next open.
    $form['vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#description' => $this->t("The value checkboxes below list this vocabulary's first-level terms. After changing this, save and reopen this filter to refresh the list."),
      '#options' => $this->getVocabularyOptions(),
      '#default_value' => $this->options['vocabulary'],
      '#weight' => -10,
      '#required' => TRUE,
    ];

    $form['taxonomy_field_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Taxonomy reference field machine name'),
      '#description' => $this->t('e.g. <code>field_categories</code>'),
      '#default_value' => $this->options['taxonomy_field_name'],
      '#weight' => -9,
      '#required' => TRUE,
    ];

    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * Level-1 terms of the configured vocabulary become the checkbox options.
   *
   * {@inheritdoc}
   */
  public function getValueOptions() {
    if (!isset($this->valueOptions)) {
      $vid = $this->options['vocabulary'];
      $this->valueOptions = $vid ? $this->getTopLevelTermOptions($vid) : [];
    }
    return $this->valueOptions;
  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->ensureMyTable();
    if (empty($this->value)) {
      return;
    }

    $vid = $this->options['vocabulary'];
    $field_name = $this->getTrimmedOption('taxonomy_field_name');
    /** @var \Drupal\taxonomy\TermStorageInterface $term_storage */
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');

    $all_matching_tids = [];
    foreach ($this->value as $uuid) {
      $terms = $term_storage->loadByProperties(['uuid' => $uuid]);
      if ($term = reset($terms)) {
        $all_matching_tids[$term->id()] = $term->id();
        // loadTree($vid, $parent_tid, NULL, FALSE) with no depth limit
        // returns ALL descendants, not just direct children.
        foreach ($term_storage->loadTree($vid, $term->id(), NULL, FALSE) as $child) {
          $all_matching_tids[$child->tid] = $child->tid;
        }
      }
    }

    if (empty($all_matching_tids)) {
      return;
    }

    $field_table = "node__{$field_name}";
    $column = "{$field_name}_target_id";

    // Use a subquery instead of a join, so that a node with several matching
    // terms is still listed once. Passing the query object, not its SQL, keeps
    // its placeholders apart from those of the view's other filters.
    /** @var \Drupal\views\Plugin\views\query\Sql $query */
    $query = $this->query;
    $subquery = $query->getConnection()->select($field_table, 'ttmf_sub');
    $subquery->addField('ttmf_sub', 'entity_id');
    $subquery->condition('ttmf_sub.' . $column, $all_matching_tids, 'IN');
    $subquery->condition('ttmf_sub.deleted', 0);

    $operator = $this->operator === 'not in' ? 'NOT IN' : 'IN';
    $query->addWhere($this->options['group'], "$this->tableAlias.nid", $subquery, $operator);
  }

}
