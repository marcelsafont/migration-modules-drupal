<?php

namespace Drupal\sync_configs\Commands;

use Drupal\Core\Database\Database;

/**
 * A Drush commandfile for taxonomies configuration management.
 */
class TaxonomiesConfigCommands extends BaseSyncConfigCommands {
/**
   * Manages taxonomies configuration.
   *
   * @param string $action
   *   The action to perform (list, export, import, etc.).
   * @param array $options
   *   An associative array of options whose values come from cli, aliases,
   *   config, etc.
   *
   * @command sync-taxonomies-config
   * @aliases taxonomiesConfig,tc
   * @option format The output format (table, json, yaml).
   * @usage taxonomies-config list
   *   List all taxonomies configurations.
   * @usage taxonomies-config export --format=yaml
   *   Export taxonomies configurations in YAML format.
   */
  public function taxonomiesConfig(string $action = 'list', array $options = ['format' => 'table']) {
    $format = $options['format'];
    $this->getTaxonomiesConfigs($format);
  }
  public function getTaxonomiesConfigs(string $format) {
    $database = $this->getMigrateDatabase();
    $query = $database->select('taxonomy_vocabulary', 'tv')
        ->fields('tv', ['vid', 'name', 'machine_name', 'description', 'weight']);
    $results = $query->execute()->fetchAll();
    
    $created_vocabularies = [];
    foreach ($results as $record) {
      // Create taxonomy vocabulary
      try {
        // Check if vocabulary already exists
        $existing_vocabulary = \Drupal::entityTypeManager()
          ->getStorage('taxonomy_vocabulary')
          ->load($record->machine_name);
          
        if ($existing_vocabulary !== NULL) {
          $created_vocabularies[] = [
            'vid' => $record->vid,
            'machine_name' => $record->machine_name,
            'name' => $record->name,
            'vocabulary_id' => $existing_vocabulary->id(),
            'vocabulary_label' => $existing_vocabulary->label(),
            'status' => 'already_exists'
          ];
          
          $this->logger()->warning("Vocabulary '{$record->machine_name}' already exists, skipping creation");
          continue;
        }
        
        // Validate the machine name
        if (empty($record->machine_name) || !preg_match('/^[a-z0-9_]+$/', $record->machine_name)) {
          throw new \InvalidArgumentException("Invalid machine name: '{$record->machine_name}'. Must contain only lowercase letters, numbers, and underscores.");
        }
        
        $vocabulary = \Drupal::entityTypeManager()
          ->getStorage('taxonomy_vocabulary')
          ->create([
            'vid' => $record->machine_name,
            'name' => $record->name,
            'description' => $record->description ?: "Vocabulary created from migration: {$record->machine_name}",
            'weight' => $record->weight ?? 0,
          ]);
        
        // Save the vocabulary
        $vocabulary->save();
        
        // Get field information for this vocabulary and create actual fields
        $queryFields = $database->select('field_config_instance', 'fci')
            ->fields('fci', ['field_id'])
            ->condition('bundle', $record->machine_name)
            ->condition('entity_type', 'taxonomy_term');
        $fieldInstances = $queryFields->execute()->fetchAll();
        
        $field_info = [];
        foreach ($fieldInstances as $fieldInstance) {
          // Get field configuration
          $fieldConfig = $this->getFieldConfigById($fieldInstance->field_id);
          
          if (!empty($fieldConfig)) {
            // Create complete field using base class method
            $field_result = $this->createCompleteField(
              $fieldConfig['field_name'],
              'taxonomy_term',
              $record->machine_name,
              $fieldConfig['type']
            );
            
            if ($field_result['status'] === 'created') {
              $field_info[] = [
                'field_id' => $fieldInstance->field_id,
                'field_name' => $fieldConfig['field_name'],
                'field_type' => $fieldConfig['type'],
                'drupal10_type' => $field_result['drupal10_type'],
                'field_created' => true,
              ];
            } else {
              $this->logger()->warning("Field creation failed for '{$fieldConfig['field_name']}': {$field_result['reason']}");
            }
          }
        }
        
        $created_vocabularies[] = [
          'vid' => $record->vid,
          'machine_name' => $record->machine_name,
          'name' => $record->name,
          'vocabulary_id' => $vocabulary->id(),
          'vocabulary_label' => $vocabulary->label(),
          'fields' => $field_info,
          'status' => 'created'
        ];
        
        $this->logger()->success("Created vocabulary '{$vocabulary->id()}' with label '{$vocabulary->label()}'");
        
      } catch (\Exception $e) {
        $created_vocabularies[] = [
          'vid' => $record->vid,
          'machine_name' => $record->machine_name,
          'name' => $record->name,
          'vocabulary_id' => null,
          'vocabulary_label' => null,
          'fields' => [],
          'status' => 'failed',
          'error' => $e->getMessage()
        ];
        
        $this->logger()->error("Failed to create vocabulary '{$record->machine_name}': " . $e->getMessage());
      }
    }
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($created_vocabularies, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($created_vocabularies));
        break;

      default:
        // Display created vocabularies summary
        $summary_rows = [];
        foreach ($created_vocabularies as $vocabulary_data) {
          $summary_rows[] = [
            $vocabulary_data['machine_name'],
            $vocabulary_data['name'],
            $vocabulary_data['vocabulary_id'] ?? 'N/A',
            $vocabulary_data['status'],
            count($vocabulary_data['fields'] ?? [])
          ];
        }
        $this->io()->table(['Machine Name', 'Name', 'Vocabulary ID', 'Status', 'Fields Count'], $summary_rows);
        break;
    }
  }

  /**
   * Create taxonomy terms from Drupal 7 migration data.
   *
   * @command sync-taxonomy-terms
   * @aliases stt
   * @option format The output format (table, json, yaml).
   * @option vocabulary Filter by specific vocabulary machine name.
   * @option limit Limit the number of terms to create (default: 50).
   * @usage sync-taxonomy-terms
   *   Create all taxonomy terms from migration data.
   * @usage sync-taxonomy-terms --vocabulary=tags --limit=10
   *   Create first 10 terms from 'tags' vocabulary.
   */
  public function createTaxonomyTerms(array $options = [
    'format' => 'table',
    'vocabulary' => null,
    'limit' => 50
  ]) {
    $format = $options['format'];
    $vocabulary_filter = $options['vocabulary'];
    $limit = (int) $options['limit'];
    
    $created_terms = $this->importTaxonomyTerms($vocabulary_filter, $limit);
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($created_terms, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($created_terms));
        break;

      default:
        $this->displayTaxonomyTermsTable($created_terms);
        break;
    }
  }

  /**
   * Import taxonomy terms from Drupal 7 database.
   *
   * @param string|null $vocabulary_filter
   *   Optional vocabulary to filter by.
   * @param int $limit
   *   Maximum number of terms to create.
   *
   * @return array
   *   Array of created terms information.
   */
  protected function importTaxonomyTerms($vocabulary_filter = null, $limit = 50): array {
    $database = $this->getMigrateDatabase();
    $created_terms = [];
    
    // Query taxonomy terms
    $query = $database->select('taxonomy_term_data', 'ttd')
      ->fields('ttd', ['tid', 'vid', 'name', 'description', 'weight'])
      ->orderBy('weight', 'ASC')
      ->orderBy('name', 'ASC');
    
    // Join with vocabulary to get machine name
    $query->join('taxonomy_vocabulary', 'tv', 'ttd.vid = tv.vid');
    $query->addField('tv', 'machine_name', 'vocabulary_machine_name');
    
    if ($vocabulary_filter) {
      $query->condition('tv.machine_name', $vocabulary_filter);
    }
    
    if ($limit > 0) {
      $query->range(0, $limit);
    }
    
    $results = $query->execute()->fetchAll();
    
    foreach ($results as $record) {
      try {
        // Check if vocabulary exists in Drupal 10
        $vocabulary = \Drupal::entityTypeManager()
          ->getStorage('taxonomy_vocabulary')
          ->load($record->vocabulary_machine_name);
          
        if (!$vocabulary) {
          $created_terms[] = [
            'tid' => $record->tid,
            'name' => $record->name,
            'vocabulary' => $record->vocabulary_machine_name,
            'status' => 'skipped',
            'reason' => 'Vocabulary not found in Drupal 10'
          ];
          continue;
        }
        
        // Check if term already exists
        $existing_terms = \Drupal::entityTypeManager()
          ->getStorage('taxonomy_term')
          ->loadByProperties([
            'name' => $record->name,
            'vid' => $record->vocabulary_machine_name,
          ]);
          
        if (!empty($existing_terms)) {
          $existing_term = reset($existing_terms);
          $created_terms[] = [
            'tid' => $record->tid,
            'name' => $record->name,
            'vocabulary' => $record->vocabulary_machine_name,
            'drupal10_tid' => $existing_term->id(),
            'status' => 'already_exists'
          ];
          continue;
        }
        
        // Create the term
        $term = \Drupal::entityTypeManager()
          ->getStorage('taxonomy_term')
          ->create([
            'name' => $record->name,
            'description' => [
              'value' => $record->description ?: '',
              'format' => 'basic_html',
            ],
            'vid' => $record->vocabulary_machine_name,
            'weight' => $record->weight ?? 0,
          ]);
        
        // Handle taxonomy term fields
        $this->populateTaxonomyTermFields($term, $record->tid, $record->vocabulary_machine_name);
        
        $term->save();
        
        $created_terms[] = [
          'tid' => $record->tid,
          'name' => $record->name,
          'vocabulary' => $record->vocabulary_machine_name,
          'drupal10_tid' => $term->id(),
          'status' => 'created'
        ];
        
        $this->logger()->success("Created term '{$record->name}' in vocabulary '{$record->vocabulary_machine_name}'");
        
      } catch (\Exception $e) {
        $created_terms[] = [
          'tid' => $record->tid,
          'name' => $record->name,
          'vocabulary' => $record->vocabulary_machine_name,
          'drupal10_tid' => null,
          'status' => 'failed',
          'error' => $e->getMessage()
        ];
        
        $this->logger()->error("Failed to create term '{$record->name}': " . $e->getMessage());
      }
    }
    
    return $created_terms;
  }

  /**
   * Populate taxonomy term fields from Drupal 7 data.
   *
   * @param \Drupal\Core\Entity\EntityInterface $term
   *   The taxonomy term entity.
   * @param int $source_tid
   *   The source term ID from Drupal 7.
   * @param string $vocabulary_machine_name
   *   The vocabulary machine name.
   */
  protected function populateTaxonomyTermFields($term, $source_tid, $vocabulary_machine_name): void {
    $database = $this->getMigrateDatabase();
    
    // Get all field instances for this vocabulary
    $query = $database->select('field_config_instance', 'fci')
      ->fields('fci', ['field_id'])
      ->condition('bundle', $vocabulary_machine_name)
      ->condition('entity_type', 'taxonomy_term');
    $field_instances = $query->execute()->fetchAll();
    
    foreach ($field_instances as $instance) {
      $field_config = $this->getFieldConfigById($instance->field_id);
      
      if (empty($field_config)) {
        continue;
      }
      
      $field_name = $field_config['field_name'];
      $field_type = $field_config['type'];
      
      // Check if the field exists in Drupal 10
      if (!$term instanceof \Drupal\Core\Entity\FieldableEntityInterface || !$term->hasField($field_name)) {
        continue;
      }
      
      // Get field data from Drupal 7
      $field_table = 'field_data_' . $field_name;
      if (!$database->schema()->tableExists($field_table)) {
        continue;
      }
      
      $field_query = $database->select($field_table, 'fd')
        ->condition('entity_type', 'taxonomy_term')
        ->condition('entity_id', $source_tid);
      
      // Add appropriate value columns
      $value_column = $field_name . '_value';
      if ($database->schema()->fieldExists($field_table, $value_column)) {
        $field_query->addField('fd', $value_column);
      }
      
      $field_data = $field_query->execute()->fetchAssoc();
      
      if ($field_data && isset($field_data[$value_column])) {
        $value = $field_data[$value_column];
        
        // Set field value based on field type
        try {
          switch ($field_type) {
            case 'text':
            case 'text_long':
            case 'text_with_summary':
              $term->set($field_name, [
                'value' => $value,
                'format' => 'basic_html',
              ]);
              break;
              
            case 'image':
              // Handle image fields (would need media migration)
              break;
              
            default:
              $term->set($field_name, $value);
              break;
          }
        } catch (\Exception $e) {
          $this->logger()->warning("Could not set field '{$field_name}' for term '{$term->label()}': " . $e->getMessage());
        }
      }
    }
  }

  /**
   * Display taxonomy terms table.
   *
   * @param array $terms
   *   Array of terms information.
   */
  protected function displayTaxonomyTermsTable(array $terms): void {
    if (empty($terms)) {
      $this->logger()->warning('No taxonomy terms found.');
      return;
    }
    
    $rows = [];
    $status_counts = ['created' => 0, 'already_exists' => 0, 'failed' => 0, 'skipped' => 0];
    
    foreach ($terms as $term) {
      $rows[] = [
        $term['name'],
        $term['vocabulary'],
        $term['drupal10_tid'] ?? 'N/A',
        $term['status'],
        isset($term['error']) ? substr($term['error'], 0, 50) . '...' : '',
      ];
      
      if (isset($status_counts[$term['status']])) {
        $status_counts[$term['status']]++;
      }
    }
    
    $this->io()->table([
      'Term Name',
      'Vocabulary',
      'Drupal 10 TID',
      'Status',
      'Error'
    ], $rows);
    
    // Display summary
    $this->output()->writeln("\n<info>Summary:</info>");
    foreach ($status_counts as $status => $count) {
      if ($count > 0) {
        $this->output()->writeln("  {$status}: {$count}");
      }
    }
  }

  /**
   * Get vocabulary hierarchy information.
   *
   * @command sync-taxonomy-hierarchy
   * @aliases sth
   * @option format The output format (table, json, yaml).
   * @option vocabulary Filter by specific vocabulary machine name.
   * @usage sync-taxonomy-hierarchy
   *   Show taxonomy hierarchy information.
   * @usage sync-taxonomy-hierarchy --vocabulary=categories
   *   Show hierarchy for specific vocabulary.
   */
  public function getTaxonomyHierarchy(array $options = [
    'format' => 'table',
    'vocabulary' => null
  ]) {
    $format = $options['format'];
    $vocabulary_filter = $options['vocabulary'];
    
    $hierarchy_info = $this->extractTaxonomyHierarchy($vocabulary_filter);
    
    switch ($format) {
      case 'json':
        $this->output()->writeln(json_encode($hierarchy_info, JSON_PRETTY_PRINT));
        break;

      case 'yaml':
        $this->output()->writeln(\Drupal::service('serialization.yaml')->encode($hierarchy_info));
        break;

      default:
        $this->displayTaxonomyHierarchyTable($hierarchy_info);
        break;
    }
  }

  /**
   * Extract taxonomy hierarchy from Drupal 7.
   *
   * @param string|null $vocabulary_filter
   *   Optional vocabulary to filter by.
   *
   * @return array
   *   Hierarchy information.
   */
  protected function extractTaxonomyHierarchy($vocabulary_filter = null): array {
    $database = $this->getMigrateDatabase();
    $hierarchy_info = [];
    
    // Query taxonomy hierarchy
    $query = $database->select('taxonomy_term_hierarchy', 'tth')
      ->fields('tth', ['tid', 'parent']);
    
    // Join with term data and vocabulary
    $query->join('taxonomy_term_data', 'ttd', 'tth.tid = ttd.tid');
    $query->join('taxonomy_vocabulary', 'tv', 'ttd.vid = tv.vid');
    $query->addField('ttd', 'name', 'term_name');
    $query->addField('tv', 'machine_name', 'vocabulary');
    
    if ($vocabulary_filter) {
      $query->condition('tv.machine_name', $vocabulary_filter);
    }
    
    $results = $query->execute()->fetchAll();
    
    foreach ($results as $record) {
      $parent_name = '';
      if ($record->parent != 0) {
        // Get parent term name
        $parent_query = $database->select('taxonomy_term_data', 'ttd')
          ->fields('ttd', ['name'])
          ->condition('tid', $record->parent);
        $parent_result = $parent_query->execute()->fetchField();
        $parent_name = $parent_result ?: 'Unknown';
      }
      
      $hierarchy_info[] = [
        'tid' => $record->tid,
        'term_name' => $record->term_name,
        'vocabulary' => $record->vocabulary,
        'parent_tid' => $record->parent,
        'parent_name' => $parent_name,
        'is_root' => $record->parent == 0,
      ];
    }
    
    return $hierarchy_info;
  }

  /**
   * Display taxonomy hierarchy table.
   *
   * @param array $hierarchy_info
   *   Hierarchy information.
   */
  protected function displayTaxonomyHierarchyTable(array $hierarchy_info): void {
    if (empty($hierarchy_info)) {
      $this->logger()->warning('No taxonomy hierarchy found.');
      return;
    }
    
    $rows = [];
    foreach ($hierarchy_info as $item) {
      $level_indicator = $item['is_root'] ? '└─' : '  └─';
      $parent_info = $item['is_root'] ? 'ROOT' : $item['parent_name'] . ' (' . $item['parent_tid'] . ')';
      
      $rows[] = [
        $item['vocabulary'],
        $level_indicator . ' ' . $item['term_name'],
        $item['tid'],
        $parent_info,
      ];
    }
    
    $this->io()->table([
      'Vocabulary',
      'Term Name',
      'TID',
      'Parent'
    ], $rows);
  }
}