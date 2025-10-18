<?php

namespace Drupal\sync_configs\Commands;

use Drupal\Core\Database\Database;

/**
 * A Drush commandfile for paragraphs configuration management.
 */
class ParagraphsConfigCommands extends BaseSyncConfigCommands {

  /**
   * Manages paragraphs configuration.
   *
   * @param string $action
   *   The action to perform (list, export, import, etc.).
   * @param array $options
   *   An associative array of options whose values come from cli, aliases,
   *   config, etc.
   *
   * @command sync-paragraphs-config
   * @aliases paragraphsConfig,pc
   * @option format The output format (table, json, yaml).
   * @usage paragraphs-config get
   *   Get all paragraphs configurations.
   */
  public function paragraphsConfig(string $action = 'list', array $options = ['format' => 'table']) {
    $format = $options['format'];
      $this->getParagraphsConfigs($format);
    // switch ($action) {
    //   case 'get':
    //     $this->getParagraphsConfigs($format);
    //     break;

    //   default:
    //     $this->logger()->error('Unknown action: ' . $action);
    //     $this->logger()->info('Available actions: list, export, import');
    //     break;
    // }
  }

  /**
   * Query field configurations by field ID.
   *
   * @param int $field_id
   *   The field ID to query (optional - if not provided, shows all fields).
   * @param array $options
   *   An associative array of options whose values come from cli, aliases,
   *   config, etc.
   *
   * @command field-config:query
   * @aliases fieldConfig,fc-query
   * @option format The output format (table, json, yaml).
   * @usage field-config:query 5
   *   Query field configuration for field ID 5.
   * @usage field-config:query --format=json
   *   Show all field configurations in JSON format.
   */
  public function queryFieldConfig($field_id = null, array $options = ['format' => 'table']) {
    $format = $options['format'];
    $database = Database::getConnection('default', 'migrate');

    if ($field_id) {
      // Query specific field ID
      $queryFieldConfig = $database->select('field_config', 'fc')
          ->fields('fc', ['id', 'field_name', 'type'])
          ->condition('id', $field_id);
      $result = $queryFieldConfig->execute()->fetchAssoc();

      if (!$result) {
        $this->logger()->error('No field configuration found for field ID: ' . $field_id);
        return;
      }

      $rows = [$result];
    } else {
      // Query all field configurations
      $rows = $this->getAllFieldConfigs($format);
    }

    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($rows, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($rows));
        break;

      default:
        $this->io()->table(['ID', 'Field Name', 'Type'], $rows);
        break;
    }
  }

  /**
   * List all paragraphs configurations.
   *
   * @param string $format
   *   The output format.
   */
  protected function getParagraphsConfigs(string $format) {
    $database = Database::getConnection('default', 'migrate');
    $query = $database->select('paragraphs_bundle', 'p')
        ->fields('p', ['bundle', 'name']);
    $results = $query->execute()->fetchAll();
    
    $created_paragraph_types = [];
    foreach ($results as $record) {
      // Create a paragraphs_type entity from $record->bundle
      try {
        $paragraph_type = \Drupal::entityTypeManager()
          ->getStorage('paragraphs_type')
          ->create([
            'id' => $record->bundle,
            'label' => $record->name,
            'description' => "Paragraph type created from bundle: {$record->bundle}",
          ]);
        
        // Save the paragraph type
        $paragraph_type->save();
        
        // Get field information for this bundle and create actual fields
        $queryFields = $database->select('field_config_instance', 'fci')
            ->fields('fci', ['field_id'])
            ->condition('bundle', $record->bundle);
        $fieldInstances = $queryFields->execute()->fetchAll();
        
        $field_info = [];
        foreach ($fieldInstances as $fieldInstance) {
          // Query field_config table to get field_name and type
          $queryFieldConfig = $database->select('field_config', 'fc')
              ->fields('fc', ['field_name', 'type'])
              ->condition('id', $fieldInstance->field_id);
          $fieldConfigs = $queryFieldConfig->execute()->fetchAll();
          
          foreach ($fieldConfigs as $fieldConfig) {
            // Create complete field using base class method
            $field_result = $this->createCompleteField(
              $fieldConfig->field_name,
              'paragraph',
              $record->bundle,
              $fieldConfig->type
            );
            
            if ($field_result['status'] === 'created') {
              $field_info[] = [
                'field_id' => $fieldInstance->field_id,
                'field_name' => $fieldConfig->field_name,
                'field_type' => $fieldConfig->type,
                'drupal10_type' => $field_result['drupal10_type'],
                'field_created' => true,
              ];
            } else {
              $this->logger()->warning("Field creation failed for '{$fieldConfig->field_name}': {$field_result['reason']}");
            }
          }
        }
        
        $created_paragraph_types[] = [
          'bundle' => $record->bundle,
          'bundle_name' => $record->name,
          'paragraph_type_id' => $paragraph_type->id(),
          'paragraph_type_label' => $paragraph_type->label(),
          'fields' => $field_info,
          'status' => 'created'
        ];
        
        $this->logger()->success("Created paragraphs_type '{$paragraph_type->id()}' with label '{$paragraph_type->label()}'");
        
      } catch (\Exception $e) {
        $created_paragraph_types[] = [
          'bundle' => $record->bundle,
          'bundle_name' => $record->name,
          'paragraph_type_id' => null,
          'paragraph_type_label' => null,
          'fields' => [],
          'status' => 'failed',
          'error' => $e->getMessage()
        ];
        
        $this->logger()->error("Failed to create paragraphs_type '{$record->bundle}': " . $e->getMessage());
      }
    }

    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($created_paragraph_types, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($created_paragraph_types));
        break;

      default:
        // Display created paragraph types summary
        $summary_rows = [];
        foreach ($created_paragraph_types as $paragraph_type_data) {
          $summary_rows[] = [
            $paragraph_type_data['bundle'],
            $paragraph_type_data['bundle_name'],
            $paragraph_type_data['paragraph_type_id'] ?? 'N/A',
            $paragraph_type_data['status'],
            count($paragraph_type_data['fields'])
          ];
        }
        $this->io()->table(['Bundle', 'Bundle Name', 'Paragraph Type ID', 'Status', 'Fields Count'], $summary_rows);
        break;
    }
  }

}