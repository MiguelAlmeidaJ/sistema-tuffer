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
    public static function find(string $carrier,string $service): ?array
    {
        try {
            $rows=self::parse((string)(PlatformSettings::all()['carrier_fiscal_directory']??''));
            return $rows[self::key($carrier,$service)]??null;
        } catch(RuntimeException) { return null; }
    }
}
