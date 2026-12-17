<?php
declare(strict_types=1);

namespace App\Services\Orders;

use App\Core\Database;
use App\Services\Payments\Asaas\AsaasClient;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Cancelamento de cobrança pendente, em Sandbox ou produção. Não realiza estorno.
 * O lock nomeado é compartilhado com AsaasChargeService::create().
 */
final class SandboxOrderCancellationService
{
    public function __construct(
        private readonly ?PDO $database = null,
        private readonly ?AsaasClient $api = null
    ) {}

    public function cancel(string $sellerOrderCode, int $selectedStoreId, int $actorId = 0, string $reason = 'Cancelamento pelo vendedor', bool $archiveVerifiedTest = false): void
    {
        if (!in_array(strtolower(trim((string) ($_ENV['ASAAS_ENV'] ?? ''))), ['sandbox','production'], true)) {
            throw new RuntimeException('Ambiente Asaas inválido.');
        }
        if ($selectedStoreId < 1) throw new RuntimeException('Loja inválida.');

        $pdo = $this->database ?? Database::connection();
        $api = $this->api ?? new AsaasClient();
        if (!$api->configured()) throw new RuntimeException('Asaas não configurado.');

        // Resolva o pagamento e o pedido ANTES do lock, mas valide tudo novamente
        // dentro da transação ao concluir.
        $lookup = $pdo->prepare(
            "SELECT so.order_id,p.id payment_id
             FROM seller_orders so
             JOIN orders o ON o.id=so.order_id
             JOIN payments p ON p.order_id=o.id AND p.provider='asaas'
             WHERE so.code=?
               AND COALESCE((SELECT sc.target_store_id FROM store_consolidations sc
                             WHERE sc.source_store_id=so.store_id),so.store_id)=?
             ORDER BY p.id DESC LIMIT 1"
        );
        $lookup->execute([$sellerOrderCode,$selectedStoreId]);
        $reference = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!is_array($reference)) throw new RuntimeException('Pedido Asaas não encontrado nesta loja.');

        $paymentId = (int) $reference['payment_id'];
        $lockName = 'asaas-payment-' . $paymentId;
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 15)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Cobrança sendo processada. Tente cancelar novamente em instantes.');
        }

        try {
            $pdo->beginTransaction();
            if ($archiveVerifiedTest) {
                $admin = $pdo->prepare("SELECT id FROM users WHERE id=? AND type='admin' AND status='active' FOR UPDATE");
                $admin->execute([$actorId]);
                if (!$admin->fetchColumn()) throw new RuntimeException('Encerramento de teste exclusivo de administrador ativo.');
            }
            $orderStmt = $pdo->prepare('SELECT id,code,status,grand_total FROM orders WHERE id=? FOR UPDATE');
            $orderStmt->execute([(int) $reference['order_id']]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($order) || $order['status'] !== 'pending_payment') {
                throw new RuntimeException('Apenas pedidos aguardando pagamento podem ser cancelados por aqui.');
            }

            $allStores = $pdo->prepare('SELECT id,status FROM seller_orders WHERE order_id=? FOR UPDATE');
            $allStores->execute([(int) $order['id']]);
            $sellerOrders = $allStores->fetchAll(PDO::FETCH_ASSOC);
            if (count($sellerOrders) !== 1 || $sellerOrders[0]['status'] !== 'pending_payment') {
                throw new RuntimeException('Pedido com múltiplas operações ou processamento iniciado requer revisão administrativa.');
            }

            $paymentCount = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE order_id=?');
            $paymentCount->execute([(int)$order['id']]);
            if ((int)$paymentCount->fetchColumn() !== 1) throw new RuntimeException('Mais de um pagamento vinculado. Revisão administrativa necessária.');
            $payStmt = $pdo->prepare('SELECT * FROM payments WHERE id=? AND order_id=? FOR UPDATE');
            $payStmt->execute([$paymentId,(int) $order['id']]);
            $payment = $payStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($payment) || $payment['provider'] !== 'asaas'
                || !in_array((string)$payment['status'], ['pending','waiting_payment','processing'], true)) {
                throw new RuntimeException('Cobrança já concluída ou em situação que exige revisão.');
            }

            if ((int)($payment['card_installments'] ?? 1) > 1) throw new RuntimeException('Cancelamento de parcelamento exige revisão administrativa no Asaas.');

            $check = $pdo->prepare("SELECT COUNT(*) FROM fiscal_documents WHERE seller_order_id=? AND status='authorized'");
            $check->execute([(int) $sellerOrders[0]['id']]);
            if ((int)$check->fetchColumn() !== 0) {
                throw new RuntimeException('Existe documento fiscal autorizado. Cancele por fluxo administrativo.');
            }
            $shipment = $pdo->prepare('SELECT * FROM shipments WHERE seller_order_id=? FOR UPDATE');
            $shipment->execute([(int) $sellerOrders[0]['id']]);
            $shipmentRows = $shipment->fetchAll(PDO::FETCH_ASSOC);
            foreach ($shipmentRows as $shipmentRow) {
                if (in_array((string)$shipmentRow['status'], ['posted','in_transit','delivered','exception'],true)
                    || in_array((string)$shipmentRow['label_purchase_status'], ['processing','failed'],true)) {
                    throw new RuntimeException('Envio em trânsito ou com operação incerta. Confira no Melhor Envio.');
                }
                if (trim((string)($shipmentRow['external_id'] ?? '')) === ''
                    && ($shipmentRow['label_purchase_status'] !== 'not_requested' || $shipmentRow['status'] === 'purchased')) {
                    throw new RuntimeException('Etiqueta sem identificação remota. Revisão necessária.');
                }
            }

            // Um job reservado não pode ser encerrado enquanto aguarda o mesmo lock.
            $jobStmt = $pdo->prepare("SELECT id,status FROM async_jobs WHERE unique_key=? FOR UPDATE");
            $jobStmt->execute(['asaas-payment:'.$paymentId]);
            $job = $jobStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($job) && $job['status'] === 'processing') throw new RuntimeException('Cobrança em processamento. Tente novamente depois.');
            if ($archiveVerifiedTest && ((string)$payment['status'] === 'processing' || !empty($payment['paid_at']))) {
                throw new RuntimeException('Pagamento em análise ou recebido. Encerramento de teste bloqueado.');
            }
            $missingVerified = false;
            $externalId = trim((string) ($payment['external_order_id'] ?? ''));
            if ($externalId === '') {
                $result = $api->get('/payments?externalReference='.rawurlencode((string)$order['code']).'&limit=10');
                $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
                $matches = array_values(array_filter($rows,static fn($p):bool =>
                    is_array($p) && ($p['externalReference'] ?? null) === $order['code']));
                if (count($matches) > 1) throw new RuntimeException('Cobranças duplicadas no Asaas. Revisão manual necessária.');
                $externalId = (string) ($matches[0]['id'] ?? '');
            }

            if ($externalId !== '') {
                if (!preg_match('/^pay_[A-Za-z0-9_-]+$/', $externalId)) {
                    throw new RuntimeException('Identificador da cobrança inválido.');
                }
                try {
                    $remote = $api->get('/payments/'.rawurlencode($externalId));
                } catch (RuntimeException $exception) {
                    if (!$archiveVerifiedTest || $exception->getCode() !== 404) throw $exception;
                    // 404 não prova ausência de pagamento. Exige confirmação administrativa
                    // independente e pesquisa adicional na conta configurada.
                    $result = $api->get('/payments?externalReference='.rawurlencode((string)$order['code']).'&limit=100');
                    if (!is_array($result['data'] ?? null) || !empty($result['hasMore']) || count($result['data']) !== 0) {
                        throw new RuntimeException('Existe cobrança por referência ou consulta incompleta. Não encerre o teste.');
                    }
                    $events = $pdo->prepare("SELECT COUNT(*) FROM asaas_webhook_events WHERE external_payment_id=? AND (event_type IN ('PAYMENT_RECEIVED','PAYMENT_CONFIRMED','PAYMENT_REFUNDED','PAYMENT_PARTIALLY_REFUNDED','PAYMENT_CHARGEBACK_REQUESTED','PAYMENT_CHARGEBACK_DISPUTE') OR status IN ('processed','review_required'))");
                    $events->execute([$externalId]);
                    if ((int)$events->fetchColumn() !== 0) throw new RuntimeException('Existe histórico financeiro remoto. Revisão necessária.');
                    $missingVerified = true;
                    $remote = null;
                }
                if (!$missingVerified) {
                if ($archiveVerifiedTest) throw new RuntimeException('Cobrança localizada. Use o cancelamento normal.');
                if (($remote['id'] ?? null) !== $externalId
                    || ($remote['externalReference'] ?? null) !== $order['code']
                    || (int)round((float)($remote['value'] ?? -1)*100) !== (int)$payment['amount_cents']) {
                    throw new RuntimeException('Dados da cobrança não correspondem ao pedido. Cancelamento bloqueado.');
                }
                $remoteStatus = strtoupper((string)($remote['status'] ?? ''));
                if (!in_array($remoteStatus, ['PENDING','OVERDUE','DELETED'], true)) {
                    throw new RuntimeException('Cobrança não está pendente no Asaas. Verifique pagamentos ou estornos antes de cancelar.');
                }
                if ($remoteStatus !== 'DELETED' && empty($remote['deleted'])) {
                    $deleted = $api->deletePayment($externalId);
                    if (($deleted['deleted'] ?? false) !== true || ($deleted['id'] ?? '') !== $externalId) {
                        throw new RuntimeException('Asaas não confirmou a exclusão da cobrança. Confira o painel antes de repetir.');
                    }
                }
                }
            } else {
                $marker = json_decode((string)($payment['provider_payload'] ?? ''),true);
                if (is_array($marker) && !empty($marker['asaas_create_attempted'])) {
                    throw new RuntimeException('Criação remota incerta: confira a cobrança no Asaas antes de cancelar.');
                }
            }

            if ($archiveVerifiedTest && !$missingVerified) throw new RuntimeException('Use o cancelamento normal para cobranças localizadas ou sem ID remoto.');
            if (is_array($job) && in_array($job['status'], ['pending','failed'], true)) {
                $pdo->prepare("UPDATE async_jobs SET status='completed',payload=JSON_OBJECT(),completed_at=NOW(),reserved_at=NULL,reserved_by=NULL,last_error=NULL WHERE id=?")->execute([$job['id']]);
            }
            // Só muda estado local depois de confirmar que a cobrança remota
            // inexiste ou foi removida. A transação conserva as reservas.
            foreach ($shipmentRows as $shipmentRow) {
                $shipmentExternalId = trim((string)($shipmentRow['external_id'] ?? ''));
                if ($shipmentExternalId !== '' && $shipmentRow['status'] !== 'cancelled') {
                    (new \App\Services\Shipping\MelhorEnvioLabelReplacementService($pdo))->cancelForPendingOrder($shipmentRow);
                }
                $pdo->prepare("UPDATE shipments SET status='cancelled',label_url=NULL WHERE id=?")->execute([(int)$shipmentRow['id']]);
            }
            (new OrderCouponService())->release($pdo,(int)$order['id']);
            (new \App\Services\Finance\MarketplaceFinancialLedgerService($pdo))->voidPending($paymentId);
            (new OrderInventoryService())->release($pdo,(int)$order['id']);
            $pdo->prepare("UPDATE payments SET status='cancelled' WHERE id=? AND status IN ('pending','waiting_payment','processing')")
                ->execute([$paymentId]);
            $pdo->prepare("UPDATE seller_orders SET status='cancelled' WHERE id=? AND status='pending_payment'")
                ->execute([(int)$sellerOrders[0]['id']]);
            $pdo->prepare("UPDATE orders SET status='cancelled'".($archiveVerifiedTest?",archived_at=NOW()":"")." WHERE id=? AND status='pending_payment'")
                ->execute([(int)$order['id']]);
            $pdo->prepare("INSERT INTO order_status_history(order_id,status,notes,created_by) VALUES(?,'cancelled',?,?)")
                ->execute([(int)$order['id'],mb_substr($reason . ($missingVerified ? ' — Asaas HTTP 404; referência sem resultados; administrador confirmou ausência de recebimento e encerramento externo; arquivado.' : ' — cobrança Asaas cancelada e remessa encerrada.'),0,500), $actorId > 0 ? $actorId : null]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
