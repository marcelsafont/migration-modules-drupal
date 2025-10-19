<?php

namespace Drupal\wordpress_migration\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Source plugin for SiteOrigin widgets from WordPress post content.
 *
 * @MigrateSource(
 *   id = "paragraphs",
 *   source_module = "wordpress_migration",
 * )
 */
class Paragraphs extends SqlBase {

  /**
   * {@inheritdoc}
   */
   public function query() {
    $query = $this->select('wp_posts', 'p')
      ->fields('p', ['ID', 'post_title', 'post_content'])
      ->condition('post_type', 'post')
      ->condition('post_status', 'publish');
    
    // Only get posts that contain siteorigin widgets
    $query->condition('post_content', '%[siteorigin_widget%', 'LIKE');
    
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'ID' => $this->t('Post ID'),
      'post_title' => $this->t('Post Title'),
      'post_content' => $this->t('Post Content'),
      'widget_id' => $this->t('Widget ID'),
      'widget_type' => $this->t('Widget Type'),
      'widget_data' => $this->t('Widget Data'),
      'widget_order' => $this->t('Widget Order'),
    ];
  }

  public function getIds() {
    return [
      'widget_id' => [
        'type' => 'string',
      ],
    ];
  }
  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    // This method is not used in our custom iterator approach
    // All processing is done in getWidgetRows()
    return parent::prepareRow($row);
  }

  /**
   * Extract SiteOrigin widgets from post content.
   *
   * @param string $content
   *   The post content.
   * @param int $post_id
   *   The post ID.
   *
   * @return array
   *   Array of extracted widgets.
   */
  protected function extractSiteOriginWidgets($content, $post_id) {
    $widgets = [];
    
    // Pattern to match siteorigin_widget shortcodes
    $pattern = '/\[siteorigin_widget\s+([^\]]+)\](.*?)\[\/siteorigin_widget\]/s';
    
    if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
      $order = 0;
      foreach ($matches as $match) {
        $order++;
        
        // Parse shortcode attributes
        $attributes = $this->parseShortcodeAttributes($match[1]);
        $widget_content = $match[2];
        
        // Create unique widget ID
        $widget_id = $post_id . '_widget_' . $order;
        
        $widgets[] = [
          'widget_id' => $widget_id,
          'post_id' => $post_id,
          'widget_type' => $attributes['class'] ?? 'unknown',
          'widget_data' => $widget_content,
          'widget_attributes' => serialize($attributes),
          'widget_order' => $order,
          'full_shortcode' => $match[0],
        ];
      }
    }
    
    return $widgets;
  }

  /**
   * Parse shortcode attributes.
   *
   * @param string $attr_string
   *   The attribute string.
   *
   * @return array
   *   Parsed attributes.
   */
  protected function parseShortcodeAttributes($attr_string) {
    $attributes = [];
    
    // Pattern to match attribute="value" or attribute='value'
    $pattern = '/(\w+)=(["\'])((?:(?!\2)[^\\\\]|\\\\.)*)\\2/';
    
    if (preg_match_all($pattern, $attr_string, $matches, PREG_SET_ORDER)) {
      foreach ($matches as $match) {
        $attributes[$match[1]] = stripslashes($match[3]);
      }
    }
    
    return $attributes;
  }

  /**
   * {@inheritdoc}
   */
  public function initializeIterator() {
    $iterator = parent::initializeIterator();
    return new \ArrayIterator($this->getWidgetRows());
  }

  /**
   * Get all widget rows by processing each post.
   *
   * @return array
   *   Array of widget rows.
   */
  protected function getWidgetRows() {
    $widget_rows = [];
    $iterator = parent::initializeIterator();
    
    foreach ($iterator as $row_data) {
      $post_content = $row_data['post_content'] ?? '';
      $post_id = $row_data['ID'] ?? 0;
      
      // Extract all widgets from this post
      $widgets = $this->extractSiteOriginWidgets($post_content, $post_id);
      
      foreach ($widgets as $widget) {
        // Merge post data with widget data
        $widget_row = array_merge($row_data, $widget);
        $widget_rows[] = $widget_row;
      }
    }
    
    return $widget_rows;
  }
}
