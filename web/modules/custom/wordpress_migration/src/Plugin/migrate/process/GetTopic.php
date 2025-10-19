<?php

namespace Drupal\wordpress_migration\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Drupal\Core\Database\Database;
use Drupal\Core\Url;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\migrate\MigrateException;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;

/**
 * Custom process plugin to get image alt text from D7 database.
 *
 * @MigrateProcessPlugin(
 *   id = "get_topic",
 * )
 */
class GetTopic extends ProcessPluginBase implements ContainerFactoryPluginInterface {
    /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager) {
    $configuration += [
      'validate_route' => TRUE,
    ];
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(\Symfony\Component\DependencyInjection\ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager')
    );
  }

  /**
   * Transforms the value by retrieving the image alt text from the source DB.
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $database = Database::getConnection('default', 'default');

    $query = $database->select('migrate_map_tags', 'tx')
          ->fields('tx', ['destid1'])
          ->condition('tx.sourceid1', $value);
    $results = $query->execute()->fetchAll();

    var_dump($results);

    return 26;
    //return $value;
  }
}
