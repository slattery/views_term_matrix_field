<?php

namespace Drupal\views_term_matrix_field;

/**
 * Shared logic for resolving a term's top-level ancestors.
 *
 * Handles multi-parent hierarchies correctly: a term can have more than one
 * parent in Drupal, so "the root" is not always singular. This walks every
 * parent branch and returns the full set of top-level ancestor term IDs,
 * rather than assuming a single linear ancestry chain.
 *
 * Classes using this trait must set $entityTypeManager.
 */
trait TopLevelTermTrait {

  /**
   * Static cache of top-level ancestor term IDs, keyed by term ID.
   *
   * @var array
   */
  protected static $topLevelAncestorCache = [];

  /**
   * Builds a #options array of all vocabularies, for a vocabulary select.
   *
   * Shared by the field and filter plugins so both dropdowns are built
   * identically.
   *
   * @param bool $include_blank
   *   Whether to prepend a "- Select -" placeholder option.
   *
   * @return array
   *   Vocabulary machine name => label, suitable for a '#options' array.
   */
  protected function getVocabularyOptions($include_blank = TRUE) {
    $options = $include_blank ? ['' => $this->t('- Select a vocabulary -')] : [];
    foreach ($this->entityTypeManager->getStorage('taxonomy_vocabulary')->loadMultiple() as $vid => $vocabulary) {
      $options[$vid] = $vocabulary->label();
    }
    return $options;
  }

  /**
   * Builds a #options array of a vocabulary's first-level terms.
   *
   * @param string $vid
   *   The vocabulary machine name.
   *
   * @return array
   *   Term UUID => label, suitable for a '#options' array.
   */
  protected function getTopLevelTermOptions(string $vid): array {
    /** @var \Drupal\taxonomy\TermStorageInterface $storage */
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $options = [];
    foreach ($storage->loadTree($vid, 0, 1, TRUE) as $term) {
      $options[$term->uuid()] = $term->label();
    }
    return $options;
  }

  /**
   * Gets a text option without the spaces around it.
   */
  protected function getTrimmedOption(string $name): string {
    // The characters are listed because the default changes in PHP 8.6.
    return trim((string) $this->options[$name], " \n\r\t\v\0");
  }

  /**
   * Returns the top-level ancestor(s) of a term.
   *
   * If the term itself has no parent (or an explicit <root> parent
   * reference), it is returned as its own top-level ancestor.
   *
   * @param int $tid
   *   The term ID to resolve.
   *
   * @return array
   *   An array of top-level term IDs, keyed by term ID for fast isset()
   *   lookups.
   */
  protected function getTopLevelAncestors($tid) {
    if (isset(self::$topLevelAncestorCache[$tid])) {
      return self::$topLevelAncestorCache[$tid];
    }

    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $roots = [];
    $visited = [];
    $queue = [$tid];

    while ($queue) {
      $current = array_shift($queue);
      if (isset($visited[$current])) {
        // Guards against parent cycles / re-processing shared ancestors.
        continue;
      }
      $visited[$current] = TRUE;

      $term = $storage->load($current);
      if (!$term) {
        continue;
      }

      $parent_ids = [];
      foreach ($term->get('parent') as $item) {
        $parent_ids[] = (int) $item->get('target_id')->getValue();
      }

      // No parent references, or an explicit <root> (0) reference,
      // means this term is itself top-level.
      if (empty($parent_ids) || in_array(0, $parent_ids, TRUE)) {
        $roots[$current] = $current;
      }

      foreach ($parent_ids as $pid) {
        if ($pid !== 0) {
          $queue[] = $pid;
        }
      }
    }

    self::$topLevelAncestorCache[$tid] = $roots;
    return $roots;
  }

}
