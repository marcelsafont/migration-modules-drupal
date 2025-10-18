<?php

namespace Drupal\cova_migracio\Plugin\migrate\source;

use Drupal\migrate\Plugin\migrate\source\SqlBase;

/**
 * Source plugin for Payment entities.
 *
 * @MigrateSource(
 *   id = "d7_payments"
 * )
 */
class Payments extends SqlBase {
  public function query() {
    $query = $this->select('payment', 'p')
      ->fields('p', ['pid']);
    $query->leftJoin('payment_line_item', 'pli', 'pli.pid = p.pid');
    $query->addField('pli', 'amount', 'amount');
    return $query;
  }

  public function fields() {
    return [
      'pid' => $this->t('Payment ID'),
      'amount' => $this->t('amount'),
    ];
  }

  public function getIds() {
    return [
      'pid' => [
        'type' => 'integer',
        'alias' => 'p',
      ],
    ];
  }
}