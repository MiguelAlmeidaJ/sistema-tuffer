<?php
declare(strict_types=1);
namespace App\Services\Shipping;
use App\Services\Settings\PlatformSettings;
use RuntimeException;
final class CarrierFiscalDirectory
{
    private static function key(string $carrier,string $service): string
    {
        return mb_strtolower(trim($carrier)).'|'.mb_strtolower(trim($service));
    }
    public static function validCnpj(string $cnpj): bool
    {
        if (!preg_match('/^[0-9]{14}$/D',$cnpj) || count(array_unique(str_split($cnpj)))===1) return false;
        foreach ([12,13] as $length) {
            $sum=0; $weight=2;
            for($i=$length-1;$i>=0;$i--) { $sum+=(int)$cnpj[$i]*$weight; $weight=$weight===9?2:$weight+1; }
            $digit=$sum%11<2?0:11-$sum%11;
            if ((int)$cnpj[$length]!==$digit) return false;
        }
        return true;
    }
    public static function parse(string $raw): array
    {
        if(strlen($raw)>20000) throw new RuntimeException('Cadastro fiscal muito extenso.');
        $rows=[];
        foreach(preg_split('/\R/u',$raw) ?: [] as $line) {
            if(trim($line)==='') continue;
            $parts=array_map('trim',explode('|',$line));
            if(count($parts)!==6) throw new RuntimeException('Informe seis campos por linha de transportadora.');
            [$carrier,$service,$cnpj,$name,$ie,$address]=$parts;
            $cnpj=preg_replace('/[.\/\-\s]/','',$cnpj);
            if($carrier===''||$service===''||$name===''||!self::validCnpj($cnpj)) throw new RuntimeException('Transportadora, modalidade, razão social ou CNPJ inválido.');
            $key=self::key($carrier,$service);
            if(isset($rows[$key])) throw new RuntimeException('Transportadora e modalidade duplicadas.');
            $rows[$key]=['carrier'=>$carrier,'service'=>$service,'cnpj'=>$cnpj,'name'=>$name,'ie'=>$ie,'address'=>$address];
        }
        return $rows;
    }
    public static function sanitize(string $raw): string
    {
        self::parse($raw);
        return trim($raw);
    }
    public const SOURCE_URL = 'https://centraldeajuda.melhorenvio.com.br/hc/pt-br/articles/31220428174356-Como-preencher-os-dados-da-etiqueta-de-frete';

    /** Published by Melhor Envio, checked 2026-12-18. No inferred addresses. */
    public static function official(string $carrier, string $service): ?array
    {
        $name = mb_strtolower(trim($carrier));
        foreach ([
            ['Azul Cargo Express', '09296295000160', 'AZUL LINHAS AEREAS BRASILEIRAS S.A.', '206265026118', ['azul cargo', 'azul cargo express', 'azul']],
            ['Buslog', '10992167000130', 'METAR LOGISTICA LTDA.', '148694458111', ['buslog']],
            ['Correios', '34028316000103', 'EMPRESA BRASILEIRA DE CORREIOS E TELEGRAFOS', '', ['correios']],
            ['iMile', '47173294000117', 'IMILE DELIVERY BRAZIL LIMITADA', '206833780116', ['imile']],
            ['Jadlog', '04884082000135', 'JADLOG LOGISTICA S.A', '149744148111', ['jadlog']],
            ['J&T Express', '42584754000186', 'J&T EXPRESS BRAZIL LTDA.', '133512711118', ['jet', 'j&t', 'j&t express', 'j&t express brazil']],
            ['LATAM Cargo', '02012862000160', 'TAM LINHAS AEREAS S/A', '112347127116', ['latam cargo', 'latam']],
            ['Loggi', '24217653000195', 'L4B Logística LTDA', '140538606113', ['loggi']],
            ['Total Express', '73939449000193', 'TEX COURIER S.A', '206214714111', ['total express']],
        ] as [$label,$cnpj,$legal,$ie,$aliases]) {
            if (in_array($name,$aliases,true) && self::validCnpj($cnpj)) {
                return ['carrier'=>$label,'service'=>$service,'cnpj'=>$cnpj,'name'=>$legal,'ie'=>$ie,'address'=>'','source'=>'melhor_envio'];
            }
        }
        return null;
    }

    public static function find(string $carrier,string $service): ?array
    {
        try {
            $rows=self::parse((string)(PlatformSettings::all()['carrier_fiscal_directory']??''));
            $override = $rows[self::key($carrier,$service)] ?? null;
            return $override !== null ? $override + ['source'=>'admin'] : self::official($carrier,$service);
        } catch(RuntimeException) { return null; }
    }
}
