<?php
$shippingTotal=(float)($shipping['shipping_total']??0);
$grandTotal=max(0,(float)$cart['total']+$shippingTotal);
$initialAddress=null;foreach($addresses as $address){if((int)$address['id']===(int)($matchedAddressId??0)){$initialAddress=$address;break;}}
$assistantService=new \App\Services\Checkout\PurchaseAssistantService();
$customerState=$assistantService->customerState($authUser??null,$addresses!==[]);
$profileComplete=$customerState['profile_complete'];
$purchaseAssistant=$assistantService->forCheckout($cart,$shipping,$customerState,(bool)$paymentConfigured,(bool)$shippingConfigured);
if (!empty($customerState['signed_in']) && empty($customerState['authenticated'])) {
    $role=(string)($authUser['type']??'');
    $purchaseAssistant['title']='Você já está conectado à Tuffer';
    $purchaseAssistant['message']='Esta sessão é de vendedor ou administração. Para comprar, o checkout atualmente exige uma conta de cliente.';
    $purchaseAssistant['action_label']='Ir para meu painel';
    $purchaseAssistant['action_url']=$role==='admin'?'/admin':'/vendedor';
    $purchaseAssistant['tone']='attention';
}
$cardConfigured=(bool)($cardConfigured??false);
?>
<?php $purchaseFlowStep='checkout'; require dirname(__DIR__,2).'/components/public/purchase-flow-progress.php'; ?>
<nav class="commerce-breadcrumb checkout-container container" aria-label="Navegação estrutural"><a href="<?=e(url('/carrinho'))?>">← Voltar ao carrinho</a></nav>
<section class="checkout-heading checkout-heading--compact checkout-container container commerce-refresh-heading">
  <div><span class="commerce-heading-kicker">FINALIZAÇÃO DE COMPRA</span><h1>Quase lá!</h1><p>Confirme seus dados, escolha a entrega e finalize com tranquilidade.</p></div>
</section>
<div class="checkout-container container"><?php require dirname(__DIR__,2).'/components/public/purchase-assistant.php'; ?></div>
<?php if (!empty($sandboxTestMode)): ?>
<div class="checkout-container container"><div class="commerce-sandbox-notice" role="status"><strong>🧪 Teste autorizado — Asaas Sandbox</strong><span>Somente sua conta de homologação pode finalizar. Não há movimentação financeira real.</span></div></div>
<?php elseif (!$paymentConfigured): ?>
<div class="checkout-container container"><div class="commerce-sandbox-notice" role="status"><strong>Checkout temporariamente pausado</strong><span><?=e((string)($checkoutAccessMessage ?? 'Checkout temporariamente pausado.'))?></span></div></div>
<?php endif; ?>
<form class="checkout-layout checkout-container container" action="<?=e(url('/checkout/finalizar'))?>" method="post" data-checkout data-shipping-postal="<?=e((string)($shipping['postal_code']??''))?>" data-quotes-url="<?=e(url('/checkout/cotacoes'))?>" data-shipping-choice-url="<?=e(url('/checkout/frete/escolher'))?>" data-payment-configured="<?=$paymentConfigured?'1':'0'?>" data-shipping-configured="<?=$shippingConfigured?'1':'0'?>" data-customer="<?=$isCustomer?'1':'0'?>" data-profile-complete="<?=$profileComplete?'1':'0'?>" data-card-configured="<?=$cardConfigured?'1':'0'?>"><?=csrf_field()?>

<div class="checkout-steps">
<section class="checkout-card <?=$isCustomer?'is-complete':'is-open'?>" data-checkout-step="identity"><button class="checkout-card__header" type="button" data-step-toggle><span><?=$isCustomer?'✓':'1'?></span><div><h2>Identificação</h2><p data-step-summary><?=$isCustomer?e($authUser['name'].' · '.$authUser['email']):'Entre para continuar'?></p></div><b>Alterar</b></button><div class="checkout-card__body"><?php if($isCustomer):?><div class="identity-confirmed"><i><?=e(mb_substr($authUser['name'],0,1))?></i><div><strong><?=e($authUser['name'])?></strong><span><?=e($authUser['email'])?></span></div><a href="<?=e(url('/minha-conta/perfil?return=/checkout'))?>">Editar meus dados</a></div><?php else:?><div class="checkout-login"><div><strong>Entre como cliente</strong><p>Seu carrinho continuará salvo.</p></div><a class="button button--dark" href="<?=e(url('/entrar?redirect=/checkout'))?>">Entrar ou criar conta</a></div><?php endif;?></div></section>

<section class="checkout-card <?=$isCustomer&&$addresses?'is-complete':'is-open'?>" data-checkout-step="address"><button class="checkout-card__header" type="button" data-step-toggle><span><?=$addresses?'✓':'2'?></span><div><h2>Onde você quer receber?</h2><p data-step-summary><?=$initialAddress?e($initialAddress['street'].', '.$initialAddress['number'].' · '.$initialAddress['city'].'/'.$initialAddress['state']):'Selecione ou cadastre um endereço'?></p></div><b>Alterar</b></button><div class="checkout-card__body"><?php if($addresses):?><div class="address-options"><?php foreach($addresses as $index=>$address):?><label class="address-option"><input type="radio" name="address_id" value="<?=(int)$address['id']?>" data-postal-code="<?=e(preg_replace('/\D+/','',$address['postal_code']))?>" data-address-summary="<?=e($address['street'].', '.$address['number'].' · '.$address['city'].'/'.$address['state'])?>" <?=(int)$address['id']===(int)($matchedAddressId??0)?'checked':''?>><span><b><?=e($address['label']?:'Endereço')?><?=$address['is_default']?' · Principal':''?></b><strong><?=e($address['recipient_name'])?></strong><small><?=e($address['street'].', '.$address['number'].($address['complement']?' · '.$address['complement']:''))?><br><?=e($address['neighborhood'].' · '.$address['city'].'/'.$address['state'])?><br>CEP <?=e($address['postal_code'])?></small><em>Selecionar</em></span></label><?php endforeach;?></div><a class="button button--secondary address-add" href="<?=e(url('/minha-conta/enderecos?return=/checkout'))?>">+ Adicionar novo endereço</a><?php elseif($isCustomer):?><div class="checkout-empty"><p>Cadastre o endereço onde deseja receber.</p><a class="button button--secondary" href="<?=e(url('/minha-conta/enderecos/novo?return=/checkout'))?>">Adicionar novo endereço</a></div><?php else:?><p class="step-placeholder">Entre para escolher o endereço de entrega.</p><?php endif;?></div></section>

<section class="checkout-card checkout-delivery-review <?=!empty($shipping['selection_complete'])&&$matchedAddressId?'is-complete':'is-open'?>" id="checkout-shipping" data-checkout-step="shipping">
 <div class="checkout-card__header checkout-delivery-review__heading"><span>3</span><div><h2>Escolha sua entrega</h2><p data-step-summary><?=!empty($shipping['selection_complete'])?'Frete selecionado':'Selecione a transportadora e confira o prazo'?></p></div><button type="button" class="checkout-shipping-change" data-checkout-open-shipping>Alterar entrega</button></div>
 <div class="checkout-card__body checkout-shipping-picker" data-shipping-groups role="region" aria-label="Modalidades de entrega" aria-live="polite">
 <?php foreach($cart['groups'] as $group):
   $storeId=(int)$group['store_id'];$state=$shipping['stores'][$storeId]??[];$selectedOption=$state['selected_option']??null; ?>
   <article data-shipping-store="<?=$storeId?>" data-store-name="<?=e($group['store_name'])?>">
     <header><div><strong><?=e($group['store_name'])?></strong><span>Selecione uma transportadora</span></div></header>
     <div class="checkout-shipping-options">
     <?php if(!empty($state['options'])):foreach($state['options'] as $option):
       $isSelected=is_array($selectedOption)&&(string)$selectedOption['id']===(string)$option['id']; ?>
       <button type="button" class="checkout-shipping-option <?=$isSelected?'is-selected':''?>" data-shipping-choice data-store-id="<?=$storeId?>" data-service-id="<?=e((string)$option['id'])?>" aria-pressed="<?=$isSelected?'true':'false'?>">
         <span><strong><?=e($option['carrier'].' · '.$option['service'])?></strong><small>Previsão: <?=e($option['arrival_min'])?> a <?=e($option['arrival_max'])?></small></span>
         <b>R$ <?=number_format((float)$option['price'],2,',','.')?></b>
       </button>
     <?php endforeach;else: ?><p class="checkout-shipping-empty"><?=e($state['message']??'Selecione seu endereço para consultar o frete.')?></p><?php endif;?>
     </div>
     <?php if(is_array($selectedOption)):?><input type="hidden" name="shipping[<?=$storeId?>]" value="<?=e((string)$selectedOption['id'])?>" data-shipping-service data-shipping-price="<?=e((string)$selectedOption['price'])?>"><?php endif;?>
   </article>
 <?php endforeach; ?>
 </div>
 <p class="checkout-shipping-feedback" data-checkout-shipping-feedback role="status" aria-live="polite"></p>
 </section>

<section class="checkout-card <?=!$addresses?'is-locked':'is-open'?>" id="checkout-payment" data-checkout-step="payment"><button class="checkout-card__header" type="button" data-step-toggle><span>4</span><div><h2>Pagamento</h2><p data-step-summary>Escolha a forma de pagamento</p></div><b>Alterar</b></button><div class="checkout-card__body"><div class="payment-options"><label><input type="radio" name="payment_method" value="pix" checked><span class="payment-icon">PIX</span><span><b>Pix</b><small>Confirmação após pagamento</small></span></label><label class="<?=$cardConfigured?'':'payment-option-disabled'?>"><input type="radio" name="payment_method" value="card" <?=$cardConfigured?'':'disabled'?>><span class="payment-icon">▣</span><span><b>Cartão de crédito</b><small><?=$cardConfigured?'Pagamento seguro na fatura Asaas':'Indisponível no momento'?></small></span></label><label><input type="radio" name="payment_method" value="boleto"><span class="payment-icon">▤</span><span><b>Boleto bancário</b><small>Vencimento em 2 dias</small></span></label></div><div class="payment-details"><div data-payment-panel="pix"><strong>Pagamento por Pix</strong><p>O QR Code será gerado após a criação segura do pedido.</p></div><div data-payment-panel="card" hidden><strong>Cartão de crédito</strong><p>O pagamento será realizado na fatura segura do Asaas. A Tuffer não coleta os dados do seu cartão.</p><?php if(!empty($installmentsEnabled)):?><label for="card-installments">Em quantas vezes deseja pagar?</label><select id="card-installments" name="card_installments"><option value="1">1x</option></select><input type="hidden" name="card_quoted_total" value="0"><p>Até 6x sem juros. Acima de 6x, acréscimo informado no total.</p><?php endif;?></div><div data-payment-panel="boleto" hidden><strong>Boleto bancário</strong><p>O boleto será gerado pelo Asaas com vencimento previsto em dois dias.</p></div></div><?php if(!$paymentConfigured):?><div class="integration-notice"><b>Pagamento temporariamente indisponível</b><p><?=e((string)($checkoutAccessMessage ?? 'Confira sua autorização de teste.'))?></p></div><?php endif;?></div></section>
</div>

<aside class="order-summary checkout-summary" id="checkout-summary"><div class="commerce-summary-eyebrow">RESUMO FINAL</div><h2>Sua compra</h2><p class="commerce-summary-subtitle">Total atualizado conforme a entrega escolhida.</p><div class="checkout-summary__items"><?php foreach($cart['groups'] as $group):foreach($group['items'] as $item):?><article><div class="checkout-summary__thumb"><?php if($item['image_url']):?><img src="<?=e($item['image_url'])?>" alt=""><?php else:?><b>T</b><?php endif;?></div><div><strong><?=e($item['name'])?></strong><small><?=(int)$item['quantity']?> unidade(s) · <?=e($group['store_name'])?></small></div><span>R$ <?=number_format((float)$item['line_total'],2,',','.')?></span></article><?php endforeach;endforeach;?></div><dl><div><dt>Produtos</dt><dd>R$ <?=number_format((float)$cart['subtotal'],2,',','.')?></dd></div><div class="discount-row"><dt>Descontos</dt><dd>− R$ <?=number_format((float)$cart['discount_total'],2,',','.')?></dd></div><div><dt>Entrega</dt><dd data-summary-shipping><?=!empty($shipping['selection_complete'])?'R$ '.number_format($shippingTotal,2,',','.') :'Selecione a entrega'?></dd></div></dl><div class="order-summary__total"><span>Total</span><strong data-summary-total data-base-total="<?=e((string)$cart['total'])?>">R$ <?=number_format($grandTotal,2,',','.')?></strong><small data-installment>Pix, boleto ou cartão via Asaas</small></div><label class="checkout-terms"><input type="checkbox" name="terms" value="1" required> <span>Li e aceito os <a href="<?=e(url('/termos-de-compra'))?>" target="_blank">Termos de Compra</a> e a <a href="<?=e(url('/politica-de-privacidade'))?>" target="_blank">Política de Privacidade</a>.</span></label><button class="button button--secondary button--block checkout-submit" type="submit" disabled data-checkout-submit>Preencha o endereço e selecione a entrega</button><div class="checkout-security"><span>✓ Dados protegidos</span><span>✓ Confirmação pelo Asaas</span></div><small class="checkout-disclaimer">Os dados de cartão são preenchidos exclusivamente no Asaas. Pix e boleto são gerados após criar o pedido.</small></aside>
</form>
<div class="mobile-checkout-action"><span><small>Total</small><strong data-mobile-total>R$ <?=number_format($grandTotal,2,',','.')?></strong></span><button class="button button--secondary" type="button" data-mobile-submit>Continuar</button></div>
