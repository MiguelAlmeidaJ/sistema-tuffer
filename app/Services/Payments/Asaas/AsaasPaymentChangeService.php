<?php
declare(strict_types=1);

namespace App\Services\Payments\Asaas;

use PDO;
use RuntimeException;
use Throwable;

/** Customer-owned pending order; only an existing unpaid single charge may be replaced. */
final class AsaasPaymentChangeService
{
    public function __construct(private readonly PDO $pdo, private readonly ?AsaasClient $api = null) {}

    public function change(string $code, int $userId, string $choice): int
    {
        if (!AsaasInstallmentPricing::enabled()) throw new RuntimeException('Alteração de pagamento temporariamente indisponível.');
        if ($userId < 1 || !preg_match('/^(pix|boleto|card):([1-9]|1[0-2]):([0-9]{1,12})$/D', $choice, $parts)) {
            throw new RuntimeException('Selecione uma forma de pagamento válida.');
        }
        $method = $parts[1];
        $count = (int) $parts[2];
        if (($method !== 'card' && $count !== 1) || ($count > 1 && !AsaasInstallmentPricing::enabled())) {
            throw new RuntimeException('Parcelamento indisponível.');
        }
        $pdo = $this->pdo;
        $api = $this->api ?? new AsaasClient();
        $stmt = $pdo->prepare("SELECT p.id FROM payments p JOIN orders o ON o.id=p.order_id JOIN users u ON u.id=o.user_id WHERE o.code=? AND o.user_id=? AND u.type='customer' AND u.status='active' AND o.status='pending_payment' AND p.provider='asaas' ORDER BY p.id DESC LIMIT 1");
        $stmt->execute([$code,$userId]);
        $paymentId = (int) $stmt->fetchColumn();
        if ($paymentId < 1) throw new RuntimeException('Pedido indisponível.');
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute(['asaas-payment-'.$paymentId]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Pagamento em processamento.');
        try {
            $pdo->beginTransaction();
            $stmt=$pdo->prepare("SELECT * FROM orders WHERE code=? AND user_id=? AND status='pending_payment' FOR UPDATE");
            $stmt->execute([$code,$userId]);
            $order=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($order)) throw new RuntimeException('Pedido alterado.');
            $stmt=$pdo->prepare('SELECT * FROM payments WHERE order_id=? FOR UPDATE');
            $stmt->execute([$order['id']]);
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            $p=$rows[0]??[];
            if (count($rows)!==1 || (int)($p['id']??0)!==$paymentId || $p['provider']!=='asaas'
                || !in_array($p['status'],['pending','waiting_payment'],true)
                || (int)($p['card_installments']??1)!==1) throw new RuntimeException('Cobrança não elegível.');
            $base=(int)round(((float)$order['products_total']+(float)$order['shipping_total']-(float)$order['discount_total'])*100);
            $plan=AsaasInstallmentPricing::quote($base,$count);
            if ((int)$parts[3]!==$plan['total'] || (int)$p['amount_cents']!==(int)round((float)$order['grand_total']*100)) {
                throw new RuntimeException('Total alterado.');
            }
            if ($p['method']===$method && $count===1) throw new RuntimeException('Escolha uma opção diferente.');
            $stmt=$pdo->prepare("SELECT id,status FROM async_jobs WHERE unique_key=? FOR UPDATE");
            $stmt->execute(['asaas-payment:'.$paymentId]);
            $job=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($job) || $job['status']!=='completed') throw new RuntimeException('Cobrança ainda em processamento.');
            $old=(string)($p['external_order_id']??'');
            if (!preg_match('/^pay_[A-Za-z0-9_-]+$/D',$old)) throw new RuntimeException('Cobrança anterior não localizada.');
            $remote=$api->get('/payments/'.rawurlencode($old));
            if (($remote['id']??null)!==$old || ($remote['externalReference']??null)!==$code
                || !empty($remote['installment']) || ($remote['billingType']??null)!==(['pix'=>'PIX','boleto'=>'BOLETO','card'=>'CREDIT_CARD'][$p['method']]??null)
                || (int)round((float)($remote['value']??-1)*100)!==(int)$p['amount_cents']
                || !in_array($remote['status']??'', ['PENDING','OVERDUE'],true)
                || !empty($remote['paymentDate']) || !empty($remote['confirmedDate'])) {
                throw new RuntimeException('Cobrança não está seguramente pendente.');
            }
            if (($remote['deleted']??false)!==true) {
                $deleted=$api->deletePayment($old);
                if (($deleted['deleted']??false)!==true || ($deleted['id']??null)!==$old) throw new RuntimeException('Remoção não confirmada.');
            }
            // Recheck after deletion; if the gateway cannot prove the old charge is unpaid, stop.
            $verified=$api->get('/payments/'.rawurlencode($old));
            if (($verified['id']??null)!==$old || ($verified['deleted']??false)!==true
                || !in_array($verified['status']??'', ['PENDING','OVERDUE'],true)
                || !empty($verified['paymentDate']) || !empty($verified['confirmedDate'])) {
                throw new RuntimeException('Remoção exige conciliação antes de nova cobrança.');
            }
            $total=$plan['total'];
            $pdo->prepare("UPDATE payments SET method=?,amount=?,amount_cents=?,status='pending',external_order_id=NULL,checkout_url=NULL,provider_payload=NULL,pix_qr_code=NULL,pix_qr_code_url=NULL,asaas_pix_image=NULL,pix_expires_at=NULL,expires_at=NULL,card_installments=?,card_base_amount_cents=?,card_installment_surcharge_cents=?,card_base_provider_rate=?,card_provider_rate=? WHERE id=?")
                ->execute([$method,number_format($total/100,2,'.',''),$total,$count,$method==='card'?$base:null,$plan['extra'],$method==='card'?$plan['base_rate']:null,$method==='card'?$plan['rate']:null,$paymentId]);
            $pdo->prepare("UPDATE orders SET grand_total=?,payment_surcharge_total=? WHERE id=?")
                ->execute([number_format($total/100,2,'.',''),number_format($plan['extra']/100,2,'.',''),$order['id']]);
            $pdo->prepare("UPDATE async_jobs SET status='pending',payload=?,attempts=0,available_at=NOW(),completed_at=NULL,failed_at=NULL,reserved_at=NULL,reserved_by=NULL,last_error=NULL WHERE id=? AND status='completed'")
                ->execute([json_encode(['payment_id'=>$paymentId],JSON_THROW_ON_ERROR),$job['id']]);
            $pdo->prepare("INSERT INTO order_status_history(order_id,status,notes,created_by) VALUES(?,'pending_payment',?,?)")
                ->execute([$order['id'],'Cliente alterou forma de pagamento; cobrança anterior removida: '.$old.'; nova opção: '.$method.' '.$count.'x.',$userId]);
            $pdo->commit();
            return (int)$order['id'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        } finally {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute(['asaas-payment-'.$paymentId]);
        }
    }
}
