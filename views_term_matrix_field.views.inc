<?php

/**
 * @file
 * Contains views_term_matrix_field.views.inc.
 */

/**
 * Implements hook_views_data_alter().
 */
function views_term_matrix_field_views_data_alter(array &$data) {
  // 1. Custom Field Plugin (Matrix Column).
  $data['node_field_data']['top_level_term_status'] = [
    'title' => t('Top Level Taxonomy Term Matrix Status'),
    'help' => t('Displays whether a node belongs to a top-level taxonomy term or any of its descendants (or a count of matching references).'),
    'field' => [
      'id' => 'top_level_term_status',
    ],
  ];

  // 2. Custom Filter Plugin (Matrix Row Filter).
  $data['node_field_data']['top_level_term_filter'] = [
    'title' => t('Has Top Level Taxonomy Term (including children)'),
    'help' => t('Filters nodes that have a specific top-level taxonomy term or any of its descendants.'),
    'filter' => [
      'id' => 'top_level_term_filter',
    ],
  ];
}
