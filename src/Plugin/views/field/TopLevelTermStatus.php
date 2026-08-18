<?php

namespace Drupal\views_term_matrix_field\Plugin\views\field;

use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\views_term_matrix_field\TopLevelTermTrait;

/**
 * Custom Views field plugin: matrix column showing whether a node is tagged
 * with a given top-level term or any of its descendants.
 *
 * @ViewsField("top_level_term_status")
 */
class TopLevelTermStatus extends FieldPluginBase implements ContainerFactoryPluginInterface {

  use TopLevelTermTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Cache of UUID => resolved term ID, shared across all rows/columns.
   *
   * @var array
   */
  protected static $targetTermCache = [];

  /**
   * Constructs a TopLevelTermStatus object.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['vocabulary'] = ['default' => ''];
    $options['target_term_identifier'] = ['default' => ''];
    $options['taxonomy_field_name'] = ['default' => 'field_your_taxonomy_field'];
    $options['display_mode'] = ['default' => 'boolean'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);

    $vocabulary_options = $this->getVocabularyOptions();

    // Nested #ajax elements inside Views UI's own config-form AJAX dialog
    // are unreliable across Drupal core versions (see drupal.org/i/2852299),
    // so this deliberately does NOT try to live-update the term select.
    // Save once after picking a vocabulary; the term select below will be
    // populated with that vocabulary's terms on the next open.
    $selected_vid = $this->options['vocabulary'];

    $form['vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('Vocabulary'),
      '#description' => $this->t('Restricts the term list below to first-level terms of this vocabulary. After changing this, save and reopen this field to refresh the term list.'),
      '#options' => $vocabulary_options,
      '#default_value' => $selected_vid,
      '#weight' => -10,
    ];

    $term_options = ['' => $this->t('- Select a term -')];
    if ($selected_vid) {
      $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
      foreach ($term_storage->loadTree($selected_vid, 0, 1, TRUE) as $term) {
        $term_options[$term->uuid()] = $term->label();
      }
    }

    $form['target_term_identifier'] = [
      '#type' => 'select',
      '#title' => $this->t('Target Top Level Term'),
      '#description' => $this->t('The first-level term this column represents. Stored internally as the term UUID.'),
      '#options' => $term_options,
      '#default_value' => $this->options['target_term_identifier'],
      '#weight' => -9,
    ];

    $form['taxonomy_field_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Taxonomy Reference Field Machine Name'),
      '#description' => $this->t('The machine name of the term reference field on the node (e.g., <code>field_categories</code>).'),
      '#default_value' => $this->options['taxonomy_field_name'],
      '#required' => TRUE,
    ];

    $form['display_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Display as'),
      '#options' => [
        'boolean' => $this->t('Checkmark / dash (true or false)'),
        'count' => $this->t('Count of matching term references (incl. children)'),
      ],
      '#default_value' => $this->options['display_mode'],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * No backing column to sort by (see query() above), so don't offer a
   * "click to sort" link on this column's header.
   */
  public function clickSortable() {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * This field is entirely computed in render() from the node's loaded
   * taxonomy reference field — it has no backing database column. The
   * default FieldPluginBase::query() would otherwise try to SELECT a
   * column literally named "top_level_term_status" and fail with a SQL
   * error, so we deliberately do nothing here.
   */
  public function query($use_groupby = FALSE) {
    // Intentionally empty.
  }

  /**
   * Resolves the configured target UUID to a term ID, once, and caches it.
   *
   * @return int|null
   *   The resolved term ID, or NULL if the UUID doesn't match a term.
   */
  protected function getTargetTid() {
    $identifier = trim($this->options['target_term_identifier']);
    if (array_key_exists($identifier, self::$targetTermCache)) {
      return self::$targetTermCache[$identifier];
    }

    $terms = $this->entityTypeManager->getStorage('taxonomy_term')
      ->loadByProperties(['uuid' => $identifier]);
    $term = reset($terms);
    $tid = $term ? (int) $term->id() : NULL;

    self::$targetTermCache[$identifier] = $tid;
    return $tid;
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $node = $this->getEntity($values);
    $field_name = trim($this->options['taxonomy_field_name']);
    $target_tid = $this->getTargetTid();
    $is_count = $this->options['display_mode'] === 'count';

    if (!$node || !$target_tid || !$node->hasField($field_name)) {
      return $is_count ? '0' : '-';
    }

    $count = 0;
    foreach ($node->get($field_name)->referencedEntities() as $term) {
      $roots = $this->getTopLevelAncestors((int) $term->id());
      if (isset($roots[$target_tid])) {
        $count++;
      }
    }

    return $is_count ? (string) $count : ($count > 0 ? '✔' : '-');
  }

}
