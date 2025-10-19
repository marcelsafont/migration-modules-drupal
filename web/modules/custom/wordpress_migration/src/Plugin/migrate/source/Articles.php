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
    $query->innerJoin('wp_term_relationships', 'tr', 'p.ID = tr.object_id');
    $query->innerJoin('wp_term_taxonomy', 'tt', 'tr.term_taxonomy_id = tt.term_taxonomy_id');
    $query->innerJoin('wp_terms', 't', 'tt.term_id = t.term_id');
    $query->condition('tt.taxonomy', 'category');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'post_title' => $this->t('Post Title'),
      'ID' => $this->t('Post ID'),
      'term_ids' => $this->t('Category Term IDs'),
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
    // Get all category term IDs for this post
    $post_id = $row->getSourceProperty('ID');
    $query = $this->select('wp_term_relationships', 'tr')
      ->fields('tr', ['term_taxonomy_id']);
    $query->innerJoin('wp_term_taxonomy', 'tt', 'tr.term_taxonomy_id = tt.term_taxonomy_id');
    $query->condition('tr.object_id', $post_id);
    $query->condition('tt.taxonomy', 'category');
    $query->addField('tt', 'term_id');
    
    $term_ids = [];
    $results = $query->execute();
    foreach ($results as $result) {
      // Each element should be an array for sub_process
      $term_ids[] = ['term_id' => $result['term_id']];
    }
    
    $row->setSourceProperty('term_ids', $term_ids);
    
    return parent::prepareRow($row);
  }
}
