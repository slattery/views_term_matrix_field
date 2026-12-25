<?php

declare(strict_types=1);

namespace Drupal\views_term_matrix_field\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for views_term_matrix_field.
 */
class ViewsTermMatrixFieldHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.views_term_matrix_field') {
      return NULL;
    }
    $topic = Url::fromRoute('help.help_topic', ['id' => 'views_term_matrix_field.building_a_matrix']);
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The Taxonomy Matrix Views Field & Filter module adds a field and a filter for views of content, to show which top-level taxonomy terms each item belongs to. See <a href=":topic">Building a table of content by top-level term</a> for how to set it up.', [':topic' => $topic->toString()]) . '</p>';
  }

}
