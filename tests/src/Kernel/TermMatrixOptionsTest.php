<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the options of the matrix field and filter.
 */
#[Group('views_term_matrix_field')]
#[RunTestsInSeparateProcesses]
class TermMatrixOptionsTest extends TermMatrixTestBase {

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

}
