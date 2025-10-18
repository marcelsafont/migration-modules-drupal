<?php

namespace Drupal\cova_migracio\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Minimalistic example for a SqlBase source plugin.
 *
 * @MigrateSource(
 *   id = "paragraphs",
 *   source_module = "cova_migracio",
 * )
 */
class Paragraphs extends SqlBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    $field_name = $this->configuration['field_name'];
    $field_names = array_map('trim', explode(',', $field_name));
    $query = $this->select('paragraphs_item', 'p')
    ->fields('p', [
      'item_id',
      'field_name',
      'bundle'
    ]);
    $query->leftJoin('field_data_field_text', 'fdt', 'fdt.entity_id = p.item_id');
    $query->addField('fdt', 'field_text_value');
    // $query->leftJoin('field_data_field_title', 'fdti', 'fdti.entity_id = p.item_id');
    // $query->addField('fdti', 'field_title_value');
    // $query->leftJoin('field_data_field_link', 'fdtl', 'fdtl.entity_id = p.item_id');
    // $query->addField('fdtl', ' field_link_url');
    // $query->leftJoin('field_data_field_nested', 'fdtn', 'fdtn.entity_id = p.item_id');
    // $query->addField('fdtn', 'field_nested_value');
    // Add condition
    $query->condition('p.field_name', $field_names, 'IN');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'item_id' => $this->t('item_id' ),
      'field_name' => $this->t('field_name'),
      'field_text_value' => $this->t('field_text_value'),
      'field_title_value' => $this->t('field_title_value'),
      'bundle' => $this->t('bundle'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return [
      "item_id" => [
        'type' => 'integer',
        'alias' => 'p'
      ]

    ];
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    // $item_id = $row->getSourceProperty('item_id');
    // $nested_values = $this->getDatabase()->select('field_data_field_nested', 'fdtn')
    //   ->fields('fdtn', ['field_nested_value'])
    //   ->condition('entity_id', $item_id)
    //   ->execute()
    //   ->fetchCol();
    // $row->setSourceProperty('field_nested_values', $nested_values);
    return parent::prepareRow($row);
  }
}
