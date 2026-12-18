<?php
declare(strict_types=1);
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Services\Shipping\CarrierFiscalDirectory;
final class CarrierFiscalDirectoryTest extends TestCase
{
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
