<?php
declare(strict_types=1);
namespace App\Services\Payments\Asaas;

use RuntimeException;

final class AsaasInstallmentPricing
{
    public static function enabled(): bool
    {
        return filter_var($_ENV['ASAAS_INSTALLMENTS_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)
            && (new AsaasClient())->checkoutEnabled()
            && (AsaasCheckoutAccess::sandbox() || (
                strtolower(trim((string) ($_ENV['ASAAS_ENV'] ?? ''))) === 'production'
                && filter_var($_ENV['ASAAS_PRODUCTION_APPROVED'] ?? false, FILTER_VALIDATE_BOOL)
            ));
    }

    public static function quote(int $base, int $count): array
    {
        if ($base < 1 || $count < 1 || $count > 12) throw new RuntimeException('Parcelamento inválido.');
        // Taxas normais contratadas: orçamento conservador, inclusive após a promoção.
        $baseRate = 349;
        $rate = $count === 1 ? 299 : ($count <= 6 ? 349 : 399);
        $extra = $count <= 6 ? 0 : intdiv($base * ($rate - $baseRate) + (10000 - $rate) - 1, 10000 - $rate);
        $total = $base + $extra;
        if ($count > 1 && intdiv($total, $count) < 500) throw new RuntimeException('Parcela mínima de R$ 5,00.');
        return ['base'=>$base,'count'=>$count,'extra'=>$extra,'total'=>$total,'base_rate'=>$baseRate/100,'rate'=>$rate/100];
    }

    public static function validateRemote(array $first, array $rows, string $code, int $count, int $total): array
    {
        $group = (string)($first['installment'] ?? '');
        if ($group === '' || count($rows) !== $count) throw new RuntimeException('Parcelamento incompleto no Asaas.');
        $ids = []; $numbers = []; $sum = 0; $paid = true;
        foreach ($rows as $row) {
            $id = (string)($row['id'] ?? '');
            $number = (int)($row['installmentNumber'] ?? 0);
            $value = (int)round((float)($row['value'] ?? 0)*100);
            if (!preg_match('/^pay_[A-Za-z0-9_-]+$/', $id) || isset($ids[$id]) || isset($numbers[$number])
                || $number < 1 || $number > $count || $value < 500
                || ($row['installment'] ?? null) !== $group || ($row['externalReference'] ?? null) !== $code
                || ($row['billingType'] ?? null) !== 'CREDIT_CARD') throw new RuntimeException('Parcela Asaas inconsistente.');
            $ids[$id] = true; $numbers[$number] = true; $sum += $value;
            $paid = $paid && in_array($row['status'] ?? '', ['CONFIRMED','RECEIVED'], true);
        }
        if ($sum !== $total || !isset($ids[$first['id'] ?? ''])) throw new RuntimeException('Total do parcelamento divergente.');
        return ['id'=>$group,'paid'=>$paid];
    }
}
