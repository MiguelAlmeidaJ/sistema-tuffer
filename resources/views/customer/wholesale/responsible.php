<div class="dashboard-heading"><div><span class="eyebrow">CADASTRO EMPRESARIAL</span><h2>Confirme seus dados.</h2><p>Confira o responsável e o endereço da empresa. Nossa equipe analisará a solicitação.</p></div></div>
<?php require __DIR__.'/_steps.php'; $r=$responsible??[]; $p=$profile??[]; $a=array_merge($suggestedAddress??[],$address??[]); ?>
<form class="panel resource-form wholesale-form" method="post" action="<?=e(url('/minha-conta/atacado/confirmar'))?>"><?=csrf_field()?>
<div class="form-section-head"><span>02</span><div><h3>Responsável pela empresa</h3><p>Reaproveitamos os dados da sua conta. Corrija se necessário.</p></div></div>
<div class="form-grid">
<?php foreach(['name'=>['Nome completo',$p['name']??''],'cpf'=>['CPF',$p['document']??''],'phone'=>['Telefone',$p['phone']??''],'email'=>['E-mail',$p['email']??''],'position'=>['Cargo','']] as $key=>[$label,$fallback]):?>
<label><?=e($label)?><?=$key==='position'?'':' *'?><input name="<?=e($key)?>" <?=$key==='position'?'':'required'?> <?=$key==='email'?'type="email"':''?> value="<?=e(old($key,$r[$key]??$fallback))?>"><?php if(error($key)):?><small class="field-error"><?=e(error($key))?></small><?php endif;?></label>
<?php endforeach;?>
</div>
<div class="form-section-head"><span>↳</span><div><h3>Endereço empresarial</h3><p>Confirme o endereço para faturamento e entrega.</p></div></div>
<div class="form-grid">
<?php foreach(['postal_code'=>'CEP','street'=>'Logradouro','number'=>'Número','complement'=>'Complemento','district'=>'Bairro','city'=>'Cidade','state'=>'UF'] as $key=>$label):?>
<label><?=e($label)?><?=$key==='complement'?'':' *'?><input name="<?=e($key)?>" <?=$key==='complement'?'':'required'?> <?=$key==='state'?'maxlength="2"':''?> value="<?=e(old($key,$a[$key]??''))?>"><?php if(error($key)):?><small class="field-error"><?=e(error($key))?></small><?php endif;?></label>
<?php endforeach;?>
</div>
<p>Não é necessário anexar documentos agora. A equipe poderá solicitá-los se precisar confirmar o vínculo com a empresa.</p>
<label class="checkbox"><input type="checkbox" name="truth" value="1" required> Declaro que os dados são verdadeiros e que estou autorizado a representar esta empresa.</label>
<label class="checkbox"><input type="checkbox" name="terms" value="1" required> Li e aceito os Termos de Compra no Atacado e a Política de Privacidade.</label>
<?php if(error('terms')):?><small class="field-error"><?=e(error('terms'))?></small><?php endif;?>
<?php require __DIR__.'/terms.php';?>
<div class="form-actions"><a class="button button--secondary" href="<?=e(url('/minha-conta/atacado/solicitar'))?>">Voltar</a><button class="button button--primary">Enviar cadastro para análise</button></div>
</form>
<?php if(!empty($account['rejection_reason'])):?><p><a href="<?=e(url('/minha-conta/atacado/solicitar?etapa=documentos'))?>">Anexar documentos solicitados pela equipe</a></p><?php endif;?>
