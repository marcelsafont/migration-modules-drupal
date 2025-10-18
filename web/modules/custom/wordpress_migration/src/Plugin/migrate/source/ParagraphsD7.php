<?php
namespace Drupal\cova_migracio\Plugin\migrate\source;
use Drupal\migrate\Row;
use Drupal\migrate_drupal\Plugin\migrate\source\d7\FieldableEntity;
/**
* D7_paragraph_item source.
*
* @MigrateSource(
*   id = "paragraphs_d7"
* )
*/
class ParagraphsD7 extends FieldableEntity {
 /**
  * {@inheritdoc}
  */
 public function query() {
  $field_name = $this->configuration['field_name'];
  $field_names = array_map('trim', explode(',', $field_name));

  $query = $this->select('paragraphs_item', 'fci')
    ->fields('fci', [
      'item_id',
      'field_name',
      'bundle',
    ]);


    $i = 1;
    foreach ($field_names as $field) {
      $alias = 'fd_' . $i;
      $query->leftJoin('field_data_' . $field, $alias, $alias . '.' . $field . '_value = fci.item_id');
      $query->fields($alias, [
        'entity_type',
        'bundle',
        'entity_id',
        $field . '_value',
      ]);
      $i++;
    }


    // Use the array of field names in the condition!
    $query->condition('fci.field_name', $field_names, 'IN');


  return $query;
 }
 /**
  * {@inheritdoc}
  */
 public function prepareRow(Row $row) {
   // If field specified, get field revision ID so there aren't issues mapping.
   if (isset($this->configuration['field_name'])) {
     $row->setSourceProperty('entity_id', $row->getSourceProperty($this->configuration['field_name'] . '_value'));
   }
   // Get field API field values.
   foreach (array_keys($this->getFields('paragraphs_item', $row->getSourceProperty('bundle'))) as $field) {
     $item_id = $row->getSourceProperty('item_id');
     $row->setSourceProperty($field, $this->getFieldValues('paragraphs_item', $field, $item_id, NULL));
   }
   return parent::prepareRow($row);
 }
 /**
  * {@inheritdoc}
  */
 public function fields() {
   $fields = [
     'item_id' => $this->t('Item ID'),
     'field_name' => $this->t('Name of field'),
   ];
   return $fields;
 }
 /**
  * {@inheritdoc}
  */
 public function getIds() {
   $ids['item_id']['type'] = 'integer';
   $ids['item_id']['alias'] = 'fci';
   return $ids;
 }
}