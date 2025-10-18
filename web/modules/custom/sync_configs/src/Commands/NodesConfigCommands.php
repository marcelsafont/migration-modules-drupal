<?php

namespace Drupal\sync_configs\Commands;

use Drupal\Core\Database\Database;

/**
 * A Drush commandfile for nodes configuration management.
 */
class NodesConfigCommands extends BaseSyncConfigCommands {
/**
   * Manages paragraphs configuration.
   *
   * @param string $action
   *   The action to perform (list, export, import, etc.).
   * @param array $options
   *   An associative array of options whose values come from cli, aliases,
   *   config, etc.
   *
   * @command sync-nodes-config
   * @aliases paragraphsConfig,pc
   * @option format The output format (table, json, yaml).
   * @usage paragraphs-config list
   *   List all paragraphs configurations.
   * @usage paragraphs-config export --format=yaml
   *   Export paragraphs configurations in YAML format.
   */
  public function paragraphsConfig(string $action = 'list', array $options = ['format' => 'table']) {
    $format = $options['format'];
    $this->getNodesConfigs($format);
    // switch ($action) {
    //   case 'get':
    //     $this->getNodesConfigs($format);
    //     break;

    //   default:
    //     $this->logger()->error('Unknown action: ' . $action);
    //     $this->logger()->info('Available actions: list, export, import');
    //     break;
    // }
  }

  public function getNodesConfigs(string $format) {
    $database = Database::getConnection('default', 'migrate');
    $query = $database->select('node_type', 'nt')
        ->fields('nt', ['type', 'name']);
    $results = $query->execute()->fetchAll();
    
    $created_content_types = [];
    foreach ($results as $record) {
      // Create a content type using type as id and name as label
      try {
        // Check if content type already exists
        $existing_content_type = \Drupal::entityTypeManager()
          ->getStorage('node_type')
          ->load($record->type);
          
        if ($existing_content_type !== NULL) {
          $created_content_types[] = [
            'id' => $record->type,
            'type' => $record->type,
            'name' => $record->name,
            'content_type_id' => $existing_content_type->id(),
            'content_type_label' => $existing_content_type->label(),
            'status' => 'already_exists'
          ];
          
          $this->logger()->warning("Content type '{$record->type}' already exists, skipping creation");
          continue;
        }
        
        // Validate the machine name
        if (empty($record->type) || !preg_match('/^[a-z0-9_]+$/', $record->type)) {
          throw new \InvalidArgumentException("Invalid machine name: '{$record->type}'. Must contain only lowercase letters, numbers, and underscores.");
        }
        
        $content_type = \Drupal::entityTypeManager()
          ->getStorage('node_type')
          ->create([
            'type' => $record->type,
            'name' => $record->name,
            'description' => "Content type created from migration: {$record->type}",
            'help' => '',
            'new_revision' => TRUE,
            'preview_mode' => DRUPAL_OPTIONAL,
            'display_submitted' => TRUE,
          ]);
        
        // Save the content type
        $content_type->save();
        
        // Get field information for this content type and create actual fields
        $queryFields = $database->select('field_config_instance', 'fci')
            ->fields('fci', ['field_id'])
            ->condition('bundle', $record->type)
            ->condition('entity_type', 'node');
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
              'node',
              $record->type,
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
        
        $created_content_types[] = [
          'type' => $record->type,
          'name' => $record->name,
          'content_type_id' => $content_type->id(),
          'content_type_label' => $content_type->label(),
          'fields' => $field_info,
          'status' => 'created'
        ];
        
        $this->logger()->success("Created content type '{$content_type->id()}' with label '{$content_type->label()}'");
        
      } catch (\Exception $e) {
        $created_content_types[] = [
          'id' => $record->type,
          'type' => $record->type,
          'name' => $record->name,
          'content_type_id' => null,
          'content_type_label' => null,
          'status' => 'failed',
          'error' => $e->getMessage()
        ];
        
        $this->logger()->error("Failed to create content type '{$record->type}': " . $e->getMessage());
      }
    }
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($created_content_types, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($created_content_types));
        break;

      default:
        // Display created content types summary
        $summary_rows = [];
        foreach ($created_content_types as $content_type_data) {
          $summary_rows[] = [
            $content_type_data['type'],
            $content_type_data['name'],
            $content_type_data['content_type_id'] ?? 'N/A',
            $content_type_data['status']
          ];
        }
        $this->io()->table(['Type', 'Name', 'Content Type ID', 'Status'], $summary_rows);
        break;
    }
  }

  /**
   * Get allowed bundles from Drupal 7 field_config_instance data column.
   *
   * @command sync-field-allowed-bundles
   * @aliases sfab
   * @option format The output format (table, json, yaml).
   * @option field-name Filter by specific field name.
   * @option entity-type Filter by entity type (default: node).
   * @option bundle Filter by specific bundle.
   * @usage sync-field-allowed-bundles
   *   List all field configurations with allowed bundles.
   * @usage sync-field-allowed-bundles --field-name=field_paragraphs
   *   Get allowed bundles for specific field.
   * @usage sync-field-allowed-bundles --entity-type=paragraphs_item
   *   Get field configurations for paragraph entities.
   */
  public function getFieldAllowedBundles(array $options = [
    'format' => 'table',
    'field-name' => null,
    'entity-type' => 'node',
    'bundle' => null
  ]) {
    $format = $options['format'];
    $field_name_filter = $options['field-name'];
    $entity_type_filter = $options['entity-type'];
    $bundle_filter = $options['bundle'];
    
    $field_configs = $this->extractFieldAllowedBundles($field_name_filter, $entity_type_filter, $bundle_filter);
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($field_configs, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($field_configs));
        break;

      default:
        $this->displayFieldAllowedBundlesTable($field_configs);
        break;
    }
  }

  /**
   * Extract allowed bundles from field_config_instance data column.
   *
   * @param string|null $field_name_filter
   *   Optional field name to filter by.
   * @param string $entity_type_filter
   *   Entity type to filter by.
   * @param string|null $bundle_filter
   *   Optional bundle to filter by.
   *
   * @return array
   *   Array of field configurations with allowed bundles.
   */
  protected function extractFieldAllowedBundles($field_name_filter = null, $entity_type_filter = 'node', $bundle_filter = null): array {
    $database = $this->getMigrateDatabase();
    $field_configs = [];
    
    // Query field_config_instance table
    $query = $database->select('field_config_instance', 'fci')
      ->fields('fci', ['id', 'field_id', 'field_name', 'entity_type', 'bundle', 'data'])
      ->condition('entity_type', $entity_type_filter);
    
    if ($field_name_filter) {
      $query->condition('field_name', $field_name_filter);
    }
    
    if ($bundle_filter) {
      $query->condition('bundle', $bundle_filter);
    }
    
    $results = $query->execute()->fetchAll();
    
    foreach ($results as $record) {
      // Get field configuration from field_config table
      $field_config = $this->getFieldConfigById($record->field_id);
      
      if (empty($field_config)) {
        continue;
      }
      
      // Unserialize the data column to extract settings
      $instance_data = [];
      if (!empty($record->data)) {
        $instance_data = unserialize($record->data);
      }
      
      // Extract allowed bundles and other relevant settings
      $allowed_bundles = $this->extractAllowedBundlesFromData($instance_data, $field_config['type']);
      $handler_settings = $this->extractHandlerSettingsFromData($instance_data);
      $widget_settings = $this->extractWidgetSettingsFromData($instance_data);
      
      $field_configs[] = [
        'instance_id' => $record->id,
        'field_id' => $record->field_id,
        'field_name' => $record->field_name,
        'field_type' => $field_config['type'],
        'entity_type' => $record->entity_type,
        'bundle' => $record->bundle,
        'allowed_bundles' => $allowed_bundles,
        'handler_settings' => $handler_settings,
        'widget_settings' => $widget_settings,
        'raw_data' => $instance_data,
      ];
    }
    
    return $field_configs;
  }

  /**
   * Extract allowed bundles from instance data based on field type.
   *
   * @param array $instance_data
   *   The unserialized instance data.
   * @param string $field_type
   *   The field type.
   *
   * @return array
   *   Array of allowed bundles information.
   */
  protected function extractAllowedBundlesFromData(array $instance_data, string $field_type): array {
    $allowed_bundles = [];
    
    // For entity reference fields (including paragraphs)
    if (in_array($field_type, ['entityreference', 'entity_reference', 'paragraphs'])) {
      // Check for target bundles in settings
      if (isset($instance_data['settings']['handler_settings']['target_bundles'])) {
        $target_bundles = $instance_data['settings']['handler_settings']['target_bundles'];
        
        if (is_array($target_bundles)) {
          foreach ($target_bundles as $bundle_key => $bundle_value) {
            // In Drupal 7, target_bundles can be stored as:
            // - array('bundle1' => 'bundle1', 'bundle2' => 'bundle2') for allowed
            // - array('bundle1' => 0, 'bundle2' => 'bundle2') for mixed allowed/disallowed
            if (!empty($bundle_value) && $bundle_value !== 0) {
              $allowed_bundles[] = [
                'bundle' => $bundle_key,
                'status' => 'allowed',
                'weight' => isset($instance_data['settings']['handler_settings']['sort']['property']) ? 0 : null,
              ];
            } elseif ($bundle_value === 0) {
              $allowed_bundles[] = [
                'bundle' => $bundle_key,
                'status' => 'disallowed',
                'weight' => null,
              ];
            }
          }
        }
      }
      
      // Check for allowed bundles in widget settings (for paragraphs)
      if ($field_type === 'paragraphs' && isset($instance_data['widget']['settings']['allowed_bundles'])) {
        $widget_allowed = $instance_data['widget']['settings']['allowed_bundles'];
        if (is_array($widget_allowed)) {
          foreach ($widget_allowed as $bundle_key => $bundle_value) {
            if (!empty($bundle_value) && $bundle_value !== 0) {
              // Avoid duplicates
              $exists = false;
              foreach ($allowed_bundles as $existing) {
                if ($existing['bundle'] === $bundle_key) {
                  $exists = true;
                  break;
                }
              }
              if (!$exists) {
                $allowed_bundles[] = [
                  'bundle' => $bundle_key,
                  'status' => 'allowed',
                  'source' => 'widget_settings',
                  'weight' => null,
                ];
              }
            }
          }
        }
      }
    }
    
    // If no specific bundles found, check if all bundles are allowed
    if (empty($allowed_bundles)) {
      // Check for "allow all" indicators
      if (isset($instance_data['settings']['handler_settings']['target_bundles'])) {
        $target_bundles = $instance_data['settings']['handler_settings']['target_bundles'];
        if (empty($target_bundles) || $target_bundles === null) {
          $allowed_bundles[] = [
            'bundle' => 'all',
            'status' => 'all_allowed',
            'weight' => null,
          ];
        }
      }
    }
    
    return $allowed_bundles;
  }

  /**
   * Extract handler settings from instance data.
   *
   * @param array $instance_data
   *   The unserialized instance data.
   *
   * @return array
   *   Handler settings information.
   */
  protected function extractHandlerSettingsFromData(array $instance_data): array {
    $handler_settings = [];
    
    if (isset($instance_data['settings']['handler_settings'])) {
      $settings = $instance_data['settings']['handler_settings'];
      
      $handler_settings = [
        'handler' => $instance_data['settings']['handler'] ?? null,
        'target_type' => $instance_data['settings']['target_type'] ?? null,
        'target_bundles' => $settings['target_bundles'] ?? null,
        'sort_field' => $settings['sort']['property'] ?? null,
        'sort_direction' => $settings['sort']['direction'] ?? null,
        'auto_create' => $settings['auto_create'] ?? false,
        'auto_create_bundle' => $settings['auto_create_bundle'] ?? null,
      ];
    }
    
    return $handler_settings;
  }

  /**
   * Extract widget settings from instance data.
   *
   * @param array $instance_data
   *   The unserialized instance data.
   *
   * @return array
   *   Widget settings information.
   */
  protected function extractWidgetSettingsFromData(array $instance_data): array {
    $widget_settings = [];
    
    if (isset($instance_data['widget'])) {
      $widget = $instance_data['widget'];
      
      $widget_settings = [
        'type' => $widget['type'] ?? null,
        'weight' => $widget['weight'] ?? 0,
        'settings' => $widget['settings'] ?? [],
      ];
      
      // Extract specific settings for paragraphs
      if (isset($widget['settings'])) {
        $settings = $widget['settings'];
        
        if (isset($settings['allowed_bundles'])) {
          $widget_settings['allowed_bundles'] = $settings['allowed_bundles'];
        }
        
        if (isset($settings['default_edit_mode'])) {
          $widget_settings['edit_mode'] = $settings['default_edit_mode'];
        }
        
        if (isset($settings['add_mode'])) {
          $widget_settings['add_mode'] = $settings['add_mode'];
        }
      }
    }
    
    return $widget_settings;
  }

  /**
   * Display field allowed bundles information in table format.
   *
   * @param array $field_configs
   *   Array of field configurations.
   */
  protected function displayFieldAllowedBundlesTable(array $field_configs): void {
    if (empty($field_configs)) {
      $this->logger()->warning('No field configurations found.');
      return;
    }
    
    $rows = [];
    foreach ($field_configs as $config) {
      $allowed_bundles_str = '';
      if (!empty($config['allowed_bundles'])) {
        $bundle_list = [];
        foreach ($config['allowed_bundles'] as $bundle_info) {
          $status_indicator = '';
          switch ($bundle_info['status']) {
            case 'allowed':
              $status_indicator = '✓';
              break;
            case 'disallowed':
              $status_indicator = '✗';
              break;
            case 'all_allowed':
              $status_indicator = '*';
              break;
          }
          $bundle_list[] = $status_indicator . $bundle_info['bundle'];
        }
        $allowed_bundles_str = implode(', ', $bundle_list);
      } else {
        $allowed_bundles_str = 'No restrictions';
      }
      
      $rows[] = [
        $config['field_name'],
        $config['field_type'],
        $config['entity_type'],
        $config['bundle'],
        $allowed_bundles_str,
        $config['handler_settings']['handler'] ?? 'N/A',
      ];
    }
    
    $this->io()->table([
      'Field Name',
      'Field Type',
      'Entity Type',
      'Bundle',
      'Allowed Bundles',
      'Handler'
    ], $rows);
    
    $this->output()->writeln("\n<info>Legend:</info>");
    $this->output()->writeln("✓ = Allowed bundle");
    $this->output()->writeln("✗ = Disallowed bundle");
    $this->output()->writeln("* = All bundles allowed");
    
    // Display detailed information for each field
    foreach ($field_configs as $config) {
      if (!empty($config['allowed_bundles']) && count($config['allowed_bundles']) > 0) {
        $this->output()->writeln("\n<info>Detailed bundles for {$config['field_name']} in {$config['bundle']}:</info>");
        foreach ($config['allowed_bundles'] as $bundle_info) {
          $source = isset($bundle_info['source']) ? " (from {$bundle_info['source']})" : '';
          $this->output()->writeln("  - {$bundle_info['bundle']}: {$bundle_info['status']}{$source}");
        }
      }
    }
  }

  /**
   * Export field allowed bundles configuration for Drupal 10 migration.
   *
   * @command sync-export-field-bundles
   * @aliases sefb
   * @option format The output format (json, yaml).
   * @option field-name Filter by specific field name.
   * @option entity-type Filter by entity type (default: node).
   * @usage sync-export-field-bundles --format=yaml
   *   Export field bundle configurations in YAML format for migration.
   */
  public function exportFieldBundlesConfig(array $options = [
    'format' => 'yaml',
    'field-name' => null,
    'entity-type' => 'node'
  ]) {
    $format = $options['format'];
    $field_name_filter = $options['field-name'];
    $entity_type_filter = $options['entity-type'];
    
    $field_configs = $this->extractFieldAllowedBundles($field_name_filter, $entity_type_filter);
    
    // Transform data for Drupal 10 migration
    $migration_config = [];
    foreach ($field_configs as $config) {
      if (!empty($config['allowed_bundles'])) {
        $drupal10_bundles = [];
        foreach ($config['allowed_bundles'] as $bundle_info) {
          if ($bundle_info['status'] === 'allowed') {
            $drupal10_bundles[$bundle_info['bundle']] = $bundle_info['bundle'];
          }
        }
        
        if (!empty($drupal10_bundles)) {
          $migration_config[$config['field_name']] = [
            'field_name' => $config['field_name'],
            'field_type' => $config['field_type'],
            'entity_type' => $config['entity_type'],
            'bundles' => array_keys($drupal10_bundles),
            'target_bundles' => $drupal10_bundles,
            'handler_settings' => [
              'target_bundles' => $drupal10_bundles,
              'sort' => ['field' => '_none'],
              'auto_create' => false,
            ],
          ];
        }
      }
    }
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($migration_config, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
      default:
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($migration_config));
        break;
    }
  }
}