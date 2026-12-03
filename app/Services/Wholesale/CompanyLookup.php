<?php
declare(strict_types=1);
namespace App\Services\Wholesale;
use RuntimeException;
final class CompanyLookup
{
    public function lookup(string $cnpj): array
    {
        if (!(new CnpjValidator())->isValid($cnpj)) throw new RuntimeException('CNPJ inválido.');
        $curl=curl_init('https://brasilapi.com.br/api/cnpj/v1/'.rawurlencode($cnpj));
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>7,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
        try { $body=curl_exec($curl); $status=curl_getinfo($curl,CURLINFO_HTTP_CODE); } finally { curl_close($curl); }
        if ($status!==200 || !is_string($body) || strlen($body)>500000) throw new RuntimeException('Consulta indisponível.');
        $d=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($d) || (new CnpjValidator())->normalize((string)($d['cnpj']??''))!==$cnpj || empty($d['razao_social'])) throw new RuntimeException('Resposta inválida.');
        return self::fields($d);
    }
    public static function fields(array $d): array
    {
        $map=['legal_name'=>'razao_social','trade_name'=>'nome_fantasia','opened_at'=>'data_inicio_atividade','business_phone'=>'ddd_telefone_1','business_email'=>'email','postal_code'=>'cep','street'=>'logradouro','number'=>'numero','complement'=>'complemento','district'=>'bairro','city'=>'municipio','state'=>'uf','registry_status'=>'descricao_situacao_cadastral'];
        $out=[];
        foreach ($map as $key=>$source) $out[$key]=mb_substr(trim((string)($d[$source]??'')),0,190);
        return $out;
    }
}
