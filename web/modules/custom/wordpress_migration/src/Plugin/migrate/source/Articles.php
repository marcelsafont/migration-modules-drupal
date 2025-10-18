<?php

namespace Drupal\wordpress_migration\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Minimalistic example for a SqlBase source plugin.
 *
 * @MigrateSource(
 *   id = "articles",
 *   source_module = "wordpress_migration",
 * )
 */
class Articles extends SqlBase {

  /**
   * {@inheritdoc}
   */
   public function query() {
    $query = $this->select('wp_posts', 'p')
      ->fields('p', ['post_title', 'ID'])
      ->condition('post_type', 'post');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'post_title' => $this->t('Post Title'),
        'ID' => $this->t('Post ID'),
    ];
  }

  public function getIds() {
    return [
      'ID' => [
        'type' => 'integer',
        'alias' => 'p',
      ],
    ];
  }
  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    return parent::prepareRow($row);
  }
}
