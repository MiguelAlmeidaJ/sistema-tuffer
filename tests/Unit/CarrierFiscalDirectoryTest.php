<?php
declare(strict_types=1);
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Services\Shipping\CarrierFiscalDirectory;
final class CarrierFiscalDirectoryTest extends TestCase
{
 public function testOfficialDirectoryAndAliases(): void {
  self::assertSame('42584754000186',CarrierFiscalDirectory::official('JeT','Standard')['cnpj']);
  self::assertSame('34028316000103',CarrierFiscalDirectory::official('Correios','PAC')['cnpj']);
  self::assertNull(CarrierFiscalDirectory::official('Transportadora desconhecida','Standard'));
  foreach (['Azul Cargo Express','Buslog','Correios','iMile','Jadlog','J&T Express','LATAM Cargo','Loggi','Total Express'] as $carrier) {
   self::assertNotNull(CarrierFiscalDirectory::official($carrier,'Standard'));
  }
 }
 public function testRejectsInvalidCnpj(): void {
  self::assertFalse(CarrierFiscalDirectory::validCnpj('00000000000000'));
  $this->expectException(\RuntimeException::class);
  CarrierFiscalDirectory::parse('JeT|Standard|12345678901234|Teste||');
 }
 public function testExactServiceAndNormalizedDocument(): void {
  $rows=CarrierFiscalDirectory::parse('JeT|Standard|11.222.333/0001-81|Empresa teste||');
  self::assertSame('11222333000181',$rows['jet|standard']['cnpj']);
  self::assertArrayNotHasKey('jet|express',$rows);
 }
}
