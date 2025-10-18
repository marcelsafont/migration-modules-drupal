<?php

namespace Drupal\sync_configs\Commands;

use Drush\Commands\DrushCommands;
use Drupal\Core\Database\Database;

/**
 * Base class for sync configuration commands with shared field utilities.
 */
abstract class BaseSyncConfigCommands extends DrushCommands {

  /**
   * Get database connection for migration.
   *
   * @return \Drupal\Core\Database\Connection
   *   The database connection.
   */
  protected function getMigrateDatabase() {
    return Database::getConnection('default', 'migrate');
  }

  /**
   * Get all field configurations.
   *
   * @param string $format
   *   The output format.
   *
   * @return array
   *   Array of all field configurations.
   */
  protected function getAllFieldConfigs($format = 'table') {
    $database = $this->getMigrateDatabase();
    $query = $database->select('field_config', 'fc')
        ->fields('fc', ['id', 'field_name', 'type']);
    $results = $query->execute()->fetchAll();
    
    $rows = [];
    foreach ($results as $record) {
      $rows[] = [
        'id' => $record->id,
        'field_name' => $record->field_name,
        'type' => $record->type,
      ];
    }
    
    return $rows;
  }

  /**
   * Query field configuration by field ID.
   *
   * @param int $field_id
   *   The field ID to query.
   *
   * @return array
   *   Array containing field_name and type.
   */
  protected function getFieldConfigById($field_id) {
    $database = $this->getMigrateDatabase();
    $queryFieldConfig = $database->select('field_config', 'fc')
        ->fields('fc', ['field_name', 'type'])
        ->condition('id', $field_id);
    $result = $queryFieldConfig->execute()->fetchAssoc();
    
    return $result ? $result : [];
  }

  /**
   * Map legacy field types to Drupal 10 field types.
   *
   * @param string $legacy_type
   *   The legacy field type.
   *
   * @return string|null
   *   The Drupal 10 field type or null if not supported.
   */
  protected function mapFieldTypeToDrupal10(string $legacy_type) {
    $type_mapping = [
      // Text fields
      'text' => 'string',
      'text_long' => 'text_long',
      'text_with_summary' => 'text_with_summary',
      'string' => 'string',
      'string_long' => 'string_long',
      
      // Date fields
      'date' => 'datetime',
      'datestamp' => 'timestamp',
      'datetime' => 'datetime',
      
      // Number fields
      'number_integer' => 'integer',
      'number_decimal' => 'decimal',
      'number_float' => 'float',
      'integer' => 'integer',
      'decimal' => 'decimal',
      'float' => 'float',
      
      // Other common fields
      'list_boolean' => 'boolean',
      'boolean' => 'boolean',
      'email' => 'email',
      'telephone' => 'telephone',
      'link_field' => 'link',
      'link' => 'link',
      'file' => 'file',
      'image' => 'entity_reference',
      'entityreference' => 'entity_reference',
      'entity_reference' => 'entity_reference',
      
      // Paragraphs fields
      'paragraphs' => 'entity_reference',
      
      // Taxonomy term reference
      'taxonomy_term_reference' => 'entity_reference',
      
      // Media and files
      'media' => 'entity_reference',
      'file_generic' => 'file',
      
      // Address field if contrib module is used
      'addressfield' => 'address',
      'address' => 'address',
      
      // List fields
      'list_text' => 'list_string',
      'list_integer' => 'list_integer',
      'list_float' => 'list_float',
    ];

    return $type_mapping[$legacy_type] ?? null;
  }

  /**
   * Create field storage for an entity type.
   *
   * @param string $field_name
   *   The field name.
   * @param string $entity_type
   *   The entity type (paragraph, node, etc.).
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type from migration data.
   * @param array $additional_settings
   *   Additional storage settings.
   *
   * @return \Drupal\Core\Entity\EntityInterface|null
   *   The field storage entity or null if creation failed.
   */
  protected function createFieldStorage(string $field_name, string $entity_type, string $field_type, string $original_type = '', array $additional_settings = []) {
    try {
      // Check if field storage already exists
      $field_storage = \Drupal::entityTypeManager()
        ->getStorage('field_storage_config')
        ->load($entity_type . '.' . $field_name);
      
      if ($field_storage) {
        $this->logger()->info("Field storage '{$field_name}' already exists for {$entity_type}");
        return $field_storage;
      }
      
      $storage_settings = $additional_settings;
      
      // Configure entity reference settings for media fields
      if ($field_type === 'entity_reference' && $original_type === 'image') {
        $storage_settings = array_merge($storage_settings, [
          'target_type' => 'media',
        ]);
      }
      
      // Configure entity reference settings for paragraphs fields
      if ($field_type === 'entity_reference' && $original_type === 'paragraphs') {
        $storage_settings = array_merge($storage_settings, [
          'target_type' => 'paragraph',
        ]);
      }
      
      // Configure entity reference settings for taxonomy term reference fields
      if ($field_type === 'entity_reference' && $original_type === 'taxonomy_term_reference') {
        $storage_settings = array_merge($storage_settings, [
          'target_type' => 'taxonomy_term',
        ]);
      }
      
      $field_storage = \Drupal::entityTypeManager()
        ->getStorage('field_storage_config')
        ->create([
          'field_name' => $field_name,
          'entity_type' => $entity_type,
          'type' => $field_type,
          'cardinality' => 1,
          'settings' => $storage_settings,
        ]);
      
      $field_storage->save();
      $this->logger()->success("Created field storage for '{$field_name}' with type '{$field_type}'");
      
      return $field_storage;
      
    } catch (\Exception $e) {
      $this->logger()->error("Failed to create field storage for '{$field_name}': " . $e->getMessage());
      return null;
    }
  }

  /**
   * Create field instance for a bundle.
   *
   * @param \Drupal\Core\Entity\EntityInterface $field_storage
   *   The field storage.
   * @param string $bundle
   *   The bundle name.
   * @param string $field_name
   *   The field name.
   * @param string $original_type
   *   The original field type from migration data.
   * @param array $additional_settings
   *   Additional instance settings.
   * @param string $entity_type
   *   The entity type.
   *
   * @return \Drupal\Core\Entity\EntityInterface|null
   *   The field instance or null if creation failed.
   */
  protected function createFieldInstance($field_storage, string $bundle, string $field_name, string $original_type = '', array $additional_settings = [], string $entity_type = 'node') {
    try {
      $instance_settings = $additional_settings;
      
      // Configure entity reference settings for media fields
      if ($original_type === 'image') {
        $instance_settings = array_merge($instance_settings, [
          'handler' => 'default:media',
          'handler_settings' => [
            'target_bundles' => ['image' => 'image'],
            'sort' => ['field' => '_none'],
            'auto_create' => false,
          ],
        ]);
      }
      
      // Configure entity reference settings for paragraphs fields
      if ($original_type === 'paragraphs') {
        $default_settings = [
          'handler' => 'default:paragraph',
          'handler_settings' => [
            'negate' => 0,
            'target_bundles' => null, // Allow all paragraph types by default
            'target_bundles_drag_drop' => [],
          ],
        ];
        
        // If additional settings contain configured paragraph types, use them
        if (isset($additional_settings['handler_settings']['target_bundles']) && 
            !empty($additional_settings['handler_settings']['target_bundles'])) {
          $default_settings['handler_settings']['target_bundles'] = $additional_settings['handler_settings']['target_bundles'];
          $default_settings['handler_settings']['target_bundles_drag_drop'] = $additional_settings['handler_settings']['target_bundles_drag_drop'] ?? [];
          
          $allowed_types = array_keys($additional_settings['handler_settings']['target_bundles']);
          $this->logger()->info("Applying paragraph type restrictions: " . implode(', ', $allowed_types));
        }
        
        $instance_settings = array_merge($instance_settings, $default_settings);
      }
      
      // Configure entity reference settings for taxonomy term reference fields
      if ($original_type === 'taxonomy_term_reference') {
        // Extract allowed vocabularies from Drupal 7 configuration
        $allowed_vocabularies = $this->extractAllowedVocabulariesFromDrupal7($field_name, $entity_type, $bundle);
        
        $taxonomy_settings = [
          'handler' => 'default:taxonomy_term',
          'handler_settings' => [
            'target_bundles' => $allowed_vocabularies,
            'sort' => ['field' => 'name', 'direction' => 'asc'],
            'auto_create' => false,
          ],
        ];
        
        if (!empty($allowed_vocabularies)) {
          $allowed_vocab_names = array_keys($allowed_vocabularies);
          $this->logger()->info("Applying vocabulary restrictions for '{$field_name}': " . implode(', ', $allowed_vocab_names));
        }
        
        $instance_settings = array_merge($instance_settings, $taxonomy_settings);
      }
      
      $field_instance = \Drupal::entityTypeManager()
        ->getStorage('field_config')
        ->create([
          'field_storage' => $field_storage,
          'bundle' => $bundle,
          'label' => ucfirst(str_replace(['field_', '_'], ['', ' '], $field_name)),
          'description' => "Field created from migration data",
          'required' => false,
          'settings' => $instance_settings,
        ]);
      
      $field_instance->save();
      $this->logger()->success("Created field instance '{$field_name}' for bundle '{$bundle}'");
      
      return $field_instance;
      
    } catch (\Exception $e) {
      $this->logger()->error("Failed to create field instance '{$field_name}' for bundle '{$bundle}': " . $e->getMessage());
      return null;
    }
  }

  /**
   * Configure field displays for form and view.
   *
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle name.
   * @param string $field_name
   *   The field name.
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type from migration data.
   */
  protected function configureFieldDisplays(string $entity_type, string $bundle, string $field_name, string $field_type, string $original_type = '') {
    try {
      // Configure form display
      $form_display = \Drupal::service('entity_display.repository')
        ->getFormDisplay($entity_type, $bundle, 'default');
      
      // Set appropriate widget based on field type
      $widget_type = $this->getDefaultWidget($field_type, $original_type);
      $widget_settings = $this->getDefaultWidgetSettings($field_type, $original_type);
      
      $form_display->setComponent($field_name, [
        'type' => $widget_type,
        'weight' => 0,
        'settings' => $widget_settings,
      ]);
      $form_display->save();
      
      // Configure view display
      $view_display = \Drupal::service('entity_display.repository')
        ->getViewDisplay($entity_type, $bundle, 'default');
      
      // Set appropriate formatter based on field type
      $formatter_type = $this->getDefaultFormatter($field_type, $original_type);
      $formatter_settings = $this->getDefaultFormatterSettings($field_type, $original_type);
      
      $view_display->setComponent($field_name, [
        'type' => $formatter_type,
        'weight' => 0,
        'settings' => $formatter_settings,
      ]);
      $view_display->save();
      
      $this->logger()->success("Configured displays for field '{$field_name}'");
      
    } catch (\Exception $e) {
      $this->logger()->warning("Could not configure displays for field '{$field_name}': " . $e->getMessage());
    }
  }

  /**
   * Get default widget for field type.
   *
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type.
   *
   * @return string
   *   The widget type.
   */
  protected function getDefaultWidget(string $field_type, string $original_type = ''): string {
    if ($field_type === 'entity_reference' && $original_type === 'image') {
      return 'media_library_widget';
    }
    
    if ($field_type === 'entity_reference' && $original_type === 'paragraphs') {
      return 'paragraphs';
    }
    
    if ($field_type === 'entity_reference' && $original_type === 'taxonomy_term_reference') {
      return 'entity_reference_autocomplete_tags';
    }
    
    $widgets = [
      'text' => 'text_textfield',
      'text_long' => 'text_textarea',
      'text_with_summary' => 'text_textarea_with_summary',
      'string' => 'string_textfield',
      'string_long' => 'string_textarea',
      'integer' => 'number',
      'decimal' => 'number',
      'float' => 'number',
      'boolean' => 'boolean_checkbox',
      'email' => 'email_default',
      'telephone' => 'telephone_default',
      'datetime' => 'datetime_default',
      'image' => 'image_image',
      'file' => 'file_generic',
      'link' => 'link_default',
      'entity_reference' => 'entity_reference_autocomplete',
    ];
    
    return $widgets[$field_type] ?? 'string_textfield';
  }

  /**
   * Get default widget settings.
   *
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type.
   *
   * @return array
   *   The widget settings.
   */
  protected function getDefaultWidgetSettings(string $field_type, string $original_type = ''): array {
    if ($field_type === 'entity_reference' && $original_type === 'image') {
      return ['media_types' => ['image']];
    }
    
    if ($field_type === 'entity_reference' && $original_type === 'paragraphs') {
      return [
        'title' => 'Paragraph',
        'title_plural' => 'Paragraphs',
        'edit_mode' => 'open',
        'add_mode' => 'dropdown',
        'form_display_mode' => 'default',
        'default_paragraph_type' => '',
      ];
    }
    
    return [];
  }

  /**
   * Get default formatter for field type.
   *
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type.
   *
   * @return string
   *   The formatter type.
   */
  protected function getDefaultFormatter(string $field_type, string $original_type = ''): string {
    if ($field_type === 'entity_reference' && $original_type === 'image') {
      return 'entity_reference_entity_view';
    }
    
    if ($field_type === 'entity_reference' && $original_type === 'paragraphs') {
      return 'entity_reference_revisions_entity_view';
    }
    
    if ($field_type === 'entity_reference' && $original_type === 'taxonomy_term_reference') {
      return 'entity_reference_label';
    }
    
    $formatters = [
      'text' => 'text_default',
      'text_long' => 'text_default',
      'text_with_summary' => 'text_summary_or_trimmed',
      'string' => 'string',
      'string_long' => 'basic_string',
      'integer' => 'number_integer',
      'decimal' => 'number_decimal',
      'float' => 'number_decimal',
      'boolean' => 'boolean',
      'email' => 'email_mailto',
      'telephone' => 'telephone_link',
      'datetime' => 'datetime_default',
      'image' => 'image',
      'file' => 'file_default',
      'link' => 'link',
      'entity_reference' => 'entity_reference_label',
      'paragraphs' => 'paragraphs'
    ];
    
    return $formatters[$field_type] ?? 'string';
  }

  /**
   * Get default formatter settings.
   *
   * @param string $field_type
   *   The Drupal 10 field type.
   * @param string $original_type
   *   The original field type.
   *
   * @return array
   *   The formatter settings.
   */
  protected function getDefaultFormatterSettings(string $field_type, string $original_type = ''): array {
    if ($field_type === 'entity_reference' && $original_type === 'image') {
      return ['view_mode' => 'default'];
    }
    
    return [];
  }

  /**
   * Get default value for field type.
   *
   * @param string $field_type
   *   The field type.
   *
   * @return mixed
   *   Default value for the field type.
   */
  protected function getDefaultValueForFieldType(string $field_type) {
    $defaults = [
      'string' => 'Sample text',
      'text' => 'Sample text content',
      'text_long' => 'Sample long text content for demonstration',
      'text_with_summary' => 'Sample text with summary',
      'integer' => 0,
      'decimal' => '0.00',
      'float' => 0.0,
      'boolean' => 0,
      'email' => 'example@example.com',
      'telephone' => '+1234567890',
      'datetime' => date('Y-m-d\TH:i:s'),
      'timestamp' => time(),
      'link' => [
        'uri' => 'https://example.com',
        'title' => 'Example Link'
      ],
    ];

    return $defaults[$field_type] ?? null;
  }

  /**
   * Configure paragraph field with specific allowed types.
   *
   * @param array $instance_settings
   *   The instance settings array to modify.
   * @param array $allowed_paragraph_types
   *   Array of paragraph type machine names to allow.
   *
   * @return array
   *   Modified instance settings.
   */
  protected function configureParagraphTypes(array $instance_settings, array $allowed_paragraph_types = []): array {
    if (!empty($allowed_paragraph_types)) {
      // Convert array to associative array format expected by Drupal
      $target_bundles = [];
      foreach ($allowed_paragraph_types as $type) {
        $target_bundles[$type] = $type;
      }
      
      $instance_settings['handler_settings']['target_bundles'] = $target_bundles;
      $instance_settings['handler_settings']['negate'] = 0;
      
      // Configure drag-drop settings for the allowed types
      $target_bundles_drag_drop = [];
      foreach ($allowed_paragraph_types as $weight => $type) {
        $target_bundles_drag_drop[$type] = [
          'enabled' => TRUE,
          'weight' => $weight,
        ];
      }
      $instance_settings['handler_settings']['target_bundles_drag_drop'] = $target_bundles_drag_drop;
    }
    
    return $instance_settings;
  }

  /**
   * Extract allowed vocabularies from Drupal 7 taxonomy_term_reference field.
   *
   * @param string $field_name
   *   The field name.
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle name.
   *
   * @return array
   *   Array of allowed vocabularies in format ['vocab_machine_name' => 'vocab_machine_name'].
   */
  protected function extractAllowedVocabulariesFromDrupal7(string $field_name, string $entity_type, string $bundle): array {
    $database = $this->getMigrateDatabase();
    $allowed_vocabularies = [];
    
    try {
      // Query field_config_instance for this specific field
      $query = $database->select('field_config_instance', 'fci')
        ->fields('fci', ['data'])
        ->condition('field_name', $field_name)
        ->condition('entity_type', $entity_type)
        ->condition('bundle', $bundle);
      
      $result = $query->execute()->fetchField();
      
      if ($result) {
        // Unserialize the data column
        $instance_data = unserialize($result);
        
        // For taxonomy_term_reference fields, check for allowed vocabularies
        if (isset($instance_data['settings']['allowed_values'])) {
          $allowed_values = $instance_data['settings']['allowed_values'];
          if (is_array($allowed_values)) {
            foreach ($allowed_values as $allowed_value) {
              if (isset($allowed_value['vocabulary'])) {
                $vocab_machine_name = $allowed_value['vocabulary'];
                $allowed_vocabularies[$vocab_machine_name] = $vocab_machine_name;
              }
            }
          }
        }
        
        // Also check if there's a specific vocabulary setting
        if (isset($instance_data['settings']['vocabulary'])) {
          $vocab_machine_name = $instance_data['settings']['vocabulary'];
          $allowed_vocabularies[$vocab_machine_name] = $vocab_machine_name;
        }
      }
      
      // If no specific vocabularies found, get from field_config table
      if (empty($allowed_vocabularies)) {
        $field_config_query = $database->select('field_config', 'fc')
          ->fields('fc', ['data'])
          ->condition('field_name', $field_name)
          ->condition('type', 'taxonomy_term_reference');
        
        $field_config_result = $field_config_query->execute()->fetchField();
        
        if ($field_config_result) {
          $field_config_data = unserialize($field_config_result);
          
          if (isset($field_config_data['settings']['allowed_values'])) {
            $allowed_values = $field_config_data['settings']['allowed_values'];
            if (is_array($allowed_values)) {
              foreach ($allowed_values as $allowed_value) {
                if (isset($allowed_value['vocabulary'])) {
                  $vocab_machine_name = $allowed_value['vocabulary'];
                  $allowed_vocabularies[$vocab_machine_name] = $vocab_machine_name;
                }
              }
            }
          }
        }
      }
      
    } catch (\Exception $e) {
      $this->logger()->warning("Could not extract allowed vocabularies for field '{$field_name}': " . $e->getMessage());
    }
    
    return $allowed_vocabularies;
  }

  /**
   * Extract allowed bundles from Drupal 7 field_config_instance data.
   *
   * @param string $field_name
   *   The field name.
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle name.
   * @param string $field_type
   *   The field type.
   *
   * @return array
   *   Array of allowed paragraph types/bundles.
   */
  protected function extractAllowedBundlesFromDrupal7(string $field_name, string $entity_type, string $bundle, string $field_type): array {
    $database = $this->getMigrateDatabase();
    $allowed_bundles = [];
    
    try {
      // Query field_config_instance for this specific field
      $query = $database->select('field_config_instance', 'fci')
        ->fields('fci', ['data'])
        ->condition('field_name', $field_name)
        ->condition('entity_type', $entity_type)
        ->condition('bundle', $bundle);
      
      $result = $query->execute()->fetchField();
      
      if ($result) {
        // Unserialize the data column
        $instance_data = unserialize($result);
        
        // Extract allowed bundles based on field type
        if ($field_type === 'paragraphs') {
          // Check settings for allowed_bundles (not in widget settings)
          if (isset($instance_data['settings']['allowed_bundles'])) {
            $widget_allowed = $instance_data['settings']['allowed_bundles'];
            if (is_array($widget_allowed)) {
              foreach ($widget_allowed as $bundle_key => $bundle_value) {
                // In Drupal 7, enabled bundles have value equal to bundle name
                // Disabled bundles have value -1 or 0
                if (!empty($bundle_value) && $bundle_value !== 0 && $bundle_value !== -1) {
                  $allowed_bundles[] = $bundle_key;
                }
              }
            }
          }
          
          // Also check handler_settings for target_bundles
          if (isset($instance_data['settings']['handler_settings']['target_bundles'])) {
            $target_bundles = $instance_data['settings']['handler_settings']['target_bundles'];
            if (is_array($target_bundles)) {
              foreach ($target_bundles as $bundle_key => $bundle_value) {
                if (!empty($bundle_value) && $bundle_value !== 0 && $bundle_value !== -1 && !in_array($bundle_key, $allowed_bundles)) {
                  $allowed_bundles[] = $bundle_key;
                }
              }
            }
          }
        }
        elseif (in_array($field_type, ['entityreference', 'entity_reference', 'taxonomy_term_reference'])) {
          // For entity reference fields, check handler_settings
          if (isset($instance_data['settings']['handler_settings']['target_bundles'])) {
            $target_bundles = $instance_data['settings']['handler_settings']['target_bundles'];
            if (is_array($target_bundles)) {
              foreach ($target_bundles as $bundle_key => $bundle_value) {
                if (!empty($bundle_value) && $bundle_value !== 0) {
                  $allowed_bundles[] = $bundle_key;
                }
              }
            }
          }
        }
      }
      
    } catch (\Exception $e) {
      $this->logger()->warning("Could not extract allowed bundles for field '{$field_name}': " . $e->getMessage());
    }
    
    return array_unique($allowed_bundles);
  }

  /**
   * Create complete field setup (storage, instance, displays).
   *
   * @param string $field_name
   *   The field name.
   * @param string $entity_type
   *   The entity type.
   * @param string $bundle
   *   The bundle name.
   * @param string $original_type
   *   The original field type from migration.
   * @param array $additional_settings
   *   Additional settings for storage and instance.
   *
   * @return array
   *   Status information about the field creation.
   */
  protected function createCompleteField(string $field_name, string $entity_type, string $bundle, string $original_type, array $additional_settings = []): array {
    // Map to Drupal 10 field type
    $drupal10_field_type = $this->mapFieldTypeToDrupal10($original_type);
    
    if (!$drupal10_field_type) {
      return [
        'field_name' => $field_name,
        'status' => 'skipped',
        'reason' => "Unknown field type: {$original_type}"
      ];
    }
    
    // Extract allowed bundles from Drupal 7 database for paragraph fields
    $allowed_paragraph_types = [];
    if ($original_type === 'paragraphs') {
      $allowed_paragraph_types = $this->extractAllowedBundlesFromDrupal7($field_name, $entity_type, $bundle, $original_type);
      
      if (!empty($allowed_paragraph_types)) {
        $this->logger()->info("Found allowed paragraph types for '{$field_name}': " . implode(', ', $allowed_paragraph_types));
      } else {
        $this->logger()->info("No specific paragraph types found for '{$field_name}', allowing all types");
      }
    }
    
    // Create field storage
    $field_storage = $this->createFieldStorage($field_name, $entity_type, $drupal10_field_type, $original_type, $additional_settings);
    if (!$field_storage) {
      return [
        'field_name' => $field_name,
        'status' => 'failed',
        'reason' => 'Field storage creation failed'
      ];
    }
    
    // Create field instance with allowed paragraph types
    $instance_additional_settings = $additional_settings;
    if ($original_type === 'paragraphs' && !empty($allowed_paragraph_types)) {
      // Use the configureParagraphTypes method to set allowed types
      $instance_additional_settings = $this->configureParagraphTypes($instance_additional_settings, $allowed_paragraph_types);
    }
    
    $field_instance = $this->createFieldInstance($field_storage, $bundle, $field_name, $original_type, $instance_additional_settings, $entity_type);
    if (!$field_instance) {
      return [
        'field_name' => $field_name,
        'status' => 'failed',
        'reason' => 'Field instance creation failed'
      ];
    }
    
    // Configure displays
    $this->configureFieldDisplays($entity_type, $bundle, $field_name, $drupal10_field_type, $original_type);
    
    return [
      'field_name' => $field_name,
      'original_type' => $original_type,
      'drupal10_type' => $drupal10_field_type,
      'allowed_bundles' => $allowed_paragraph_types,
      'status' => 'created'
    ];
  }

}