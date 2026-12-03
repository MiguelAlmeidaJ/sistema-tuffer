<div class="dashboard-heading"><div><span class="eyebrow">CADASTRO EMPRESARIAL</span><h2>Vamos conhecer sua empresa.</h2><p>Informe o CNPJ e confira os dados preenchidos automaticamente.</p></div></div>
<?php require __DIR__ . '/_steps.php'; ?>
<form class="panel resource-form wholesale-form" method="post" action="<?= e(url('/minha-conta/atacado/empresa')) ?>"><?= csrf_field() ?>
<div class="form-section-head"><span>01</span><div><h3>Dados da empresa</h3><p>Campos com * são obrigatórios.</p></div></div><div class="form-grid">
<label>CNPJ *<input name="cnpj" required maxlength="18" autocomplete="off" value="<?= e(old('cnpj', $account['cnpj'] ?? '')) ?>" placeholder="00.000.000/0000-00"><?php if(error('cnpj')):?><small class="field-error"><?=e(error('cnpj'))?></small><?php endif;?></label>
<div><button type="button" class="button button--secondary" data-company-lookup>Buscar minha empresa</button><p data-company-feedback role="status" aria-live="polite"></p></div>
<label>Razão social *<input name="legal_name" required value="<?= e(old('legal_name', $account['legal_name'] ?? '')) ?>"><?php if(error('legal_name')):?><small class="field-error"><?=e(error('legal_name'))?></small><?php endif;?></label>
<label>Nome fantasia<input name="trade_name" value="<?= e(old('trade_name', $account['trade_name'] ?? '')) ?>"><?php if(error('trade_name')):?><small class="field-error"><?=e(error('trade_name'))?></small><?php endif;?></label>
<label>Data de abertura<input type="date" name="opened_at" value="<?= e(old('opened_at', $account['opened_at'] ?? '')) ?>"></label>
<label>Situação da inscrição estadual<select name="state_registration_status" data-ie-status><option value="">Não sei informar</option><?php foreach(['taxpayer'=>'Contribuinte','exempt'=>'Isento','non_taxpayer'=>'Não contribuinte'] as $value=>$label):?><option value="<?=e($value)?>" <?= old('state_registration_status',$account['state_registration_status']??'')===$value?'selected':'' ?>><?=e($label)?></option><?php endforeach;?></select><?php if(error('state_registration_status')):?><small class="field-error"><?=e(error('state_registration_status'))?></small><?php endif;?></label>
<label data-ie-field>Inscrição estadual<input name="state_registration" value="<?= e(old('state_registration', $account['state_registration'] ?? '')) ?>"><?php if(error('state_registration')):?><small class="field-error"><?=e(error('state_registration'))?></small><?php endif;?></label>
<label>Telefone comercial<input name="business_phone" data-mask="phone" value="<?= e(old('business_phone', $account['business_phone'] ?? '')) ?>"></label>
<label>E-mail comercial<input type="email" name="business_email" value="<?= e(old('business_email', $account['business_email'] ?? '')) ?>"><?php if(error('business_email')):?><small class="field-error"><?=e(error('business_email'))?></small><?php endif;?></label>
<?php foreach(['website','business_segment','average_monthly_volume'] as $key):?><input type="hidden" name="<?=e($key)?>" value="<?=e((string)($account[$key]??''))?>"><?php endforeach;?>
<?php foreach(['postal_code','street','number','complement','district','city','state'] as $key):?><input type="hidden" name="hint_<?=e($key)?>"><?php endforeach;?>
</div><div class="form-actions"><a class="button button--secondary" href="<?=e(url('/minha-conta/atacado'))?>">Voltar</a><button class="button button--primary">Continuar</button></div></form>

<script src="<?=e(url('/assets/js/wholesale-lookup.js'))?>" defer></script>
<div hidden data-company-endpoint="<?=e(url('/minha-conta/atacado/consultar-cnpj'))?>"></div>
