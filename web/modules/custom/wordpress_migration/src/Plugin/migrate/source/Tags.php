<?php

namespace Drupal\wordpress_migration\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Minimalistic example for a SqlBase source plugin.
 *
 * @MigrateSource(
 *   id = "tags",
 *   source_module = "wordpress_migration",
 * )
 */
class Tags extends SqlBase {

  /**
   * {@inheritdoc}
   */
   public function query() {
    $query = $this->select('wp_term_taxonomy', 't')
      ->fields('t', ['term_id', 'taxonomy']);
    $query->leftJoin('wp_terms', 'terms', 't.term_id = terms.term_id');
    $query->addField('terms', 'name');
    $query->addField('terms', 'slug');
    $query->addField('terms', 'term_id');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'term_id' => $this->t('Term ID'),
      'name' => $this->t('Name'),
      'slug' => $this->t('Slug'),
    ];
  }

  public function getIds() {
    return [
      'term_id' => [
        'type' => 'integer',
        'alias' => 't',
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
