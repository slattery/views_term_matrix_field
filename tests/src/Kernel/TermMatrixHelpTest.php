<?php

declare(strict_types=1);

namespace Drupal\Tests\views_term_matrix_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the module's help page and help topic.
 */
#[Group('views_term_matrix_field')]
#[RunTestsInSeparateProcesses]
class TermMatrixHelpTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'help',
    'field',
    'filter',
    'text',
    'node',
    'taxonomy',
    'views',
    'views_term_matrix_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    $this->setUpCurrentUser([], ['access help pages']);
  }

  /**
   * Requests a page and returns its HTML.
   */
  protected function getPage(string $path): string {
    $response = $this->container->get('http_kernel')->handle(Request::create($path));
    $this->assertSame(200, $response->getStatusCode());
    return (string) $response->getContent();
  }

  /**
   * Tests that the help page links to the help topic.
   */
  public function testHelpPage(): void {
    $this->assertStringContainsString(
      'href="/admin/help/topic/views_term_matrix_field.building_a_matrix"',
      $this->getPage('/admin/help/views_term_matrix_field'),
    );
  }

  /**
   * Tests that the help topic names the field and filter as Views does.
   */
  public function testHelpTopic(): void {
    $html = $this->getPage('/admin/help/topic/views_term_matrix_field.building_a_matrix');
    $this->assertStringContainsString('Building a table of content by top-level term', $html);
    $data = $this->container->get('views.views_data')->get('node_field_data');
    $this->assertStringContainsString((string) $data['top_level_term_status']['title'], $html);
    $this->assertStringContainsString((string) $data['top_level_term_filter']['title'], $html);
  }

}
