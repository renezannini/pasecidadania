<?php
declare(strict_types=1);

/** Rates are BRL per unit. Snapshots come from the server, never the request. */
function quoteTotals(array &$d, ?array $old, array $available): void {
    $legacy=$old && !isset($old['calculationVersion']);
    if ($old && $d['currency']!==$old['currency']) fail('Para mudar a moeda, crie outro orçamento. Os valores históricos devem ser preservados.');
    $snapshots=$old['rateSnapshots']??[];
    $rateFor=function(string $code) use (&$snapshots,$available): float {
        if ($code==='BRL') return 1.0;
        if (isset($snapshots[$code])) return number($snapshots[$code]['rate'],0.000001,999999);
        $rate=$available[$code]??null;
        $at=$rate?strtotime($rate['fetchedAt']??''):false;
        if (!$rate || !$at || $at>time()+300 || time()-$at>72*3600) fail('Atualize a cotação de '.$code.' antes de incluir essa moeda no orçamento.');
        $value=number($rate['rate']??0,0.000001,999999);
        $snapshots[$code]=['rate'=>$value,'source'=>txt($rate['source']??'',500,true),'at'=>$rate['fetchedAt']];
        return $value;
    };
    if (!$legacy) {
        $d['exchangeRate']=$rateFor($d['currency']);
        $d['rateSource']=$d['currency']==='BRL'?'BRL':$snapshots[$d['currency']]['source'];
        $d['rateAt']=$d['currency']==='BRL'?'':$snapshots[$d['currency']]['at'];
    } else {
        $d['exchangeRate']=number($old['exchangeRate']??1,0.000001,999999);
        $d['rateSource']=$old['rateSource']??''; $d['rateAt']=$old['rateAt']??'';
        unset($d['calculationVersion'],$d['rateSnapshots']);
    }
    if (!is_array($d['items']??null)||count($d['items'])<1||count($d['items'])>200) fail('Informe entre 1 e 200 itens.');
    $gross=$cost=$itemDiscount=$fees=$repassed=0;
    foreach($d['items'] as &$item) {
        if (!is_array($item)) fail('Item inválido.');
        keys($item,['serviceId','code','name','supplierId','quantity','unitPrice','estimatedCost','officialFee','extraCost','passThrough','discount','currency']);
        foreach(['serviceId','code','name','supplierId'] as $k) $item[$k]=txt($item[$k]??'',190,$k==='name');
        foreach(['quantity','unitPrice','estimatedCost','officialFee','extraCost','discount'] as $k) $item[$k]=round(number($item[$k]??($k==='quantity'?1:0),$k==='quantity'?0.01:0,999999999),2);
        $item['currency']=choice($item['currency']??$d['currency'],['BRL','EUR','USD','GBP']);
        $item['passThrough']=(bool)($item['passThrough']??false);
        if ($legacy && $item['currency']!==$d['currency']) fail('Orçamento antigo: use um novo orçamento para combinar moedas.');
        $factor=$legacy||$item['currency']===$d['currency']?1:$rateFor($item['currency'])/$rateFor($d['currency']);
        $line=round($item['quantity']*$item['unitPrice']*$factor,2);
        $deduction=round($item['discount']*$factor,2);
        if (!$legacy && $deduction>$line) fail('O desconto do item supera seu valor.');
        if ($legacy) {
            $gross+=max(0,$item['quantity']*$item['unitPrice']-$item['discount']);
            $cost+=$item['quantity']*($item['estimatedCost']+$item['extraCost'])+($item['passThrough']?0:$item['officialFee']);
        } else {
            $gross+=$line; $itemDiscount+=$deduction;
            $fee=round($item['quantity']*$item['officialFee']*$factor,2); $fees+=$fee;
            if ($item['passThrough']) $repassed+=$fee;
            $cost+=round($item['quantity']*($item['estimatedCost']+$item['extraCost'])*$factor,2)+$fee;
        }
    }
    unset($item);
    if ($legacy) {
        $discount=$d['discountType']==='percent'?$gross*min(100,$d['discountValue'])/100:min($gross,$d['discountValue']);
        $net=max(0,$gross-$discount);
        $d['totals']=['gross'=>round($gross,2),'discount'=>round($discount,2),'net'=>round($net,2),'cost'=>round($cost,2),'result'=>round($net-$cost,2),'margin'=>$net>0?round(($net-$cost)/$net*100,2):0];
        return;
    }
    $subtotal=$gross-$itemDiscount;
    if (!$legacy && ($d['discountType']==='percent'?$d['discountValue']>100:$d['discountValue']>$subtotal)) fail('Desconto geral acima do permitido.');
    $discount=round($d['discountType']==='percent'?$subtotal*min(100,$d['discountValue'])/100:min($subtotal,$d['discountValue']),2);
    $net=round(max(0,$subtotal-$discount)+$repassed,2); $cost=round($cost,2);
    if (!$legacy && $d['downPayment']>$net) fail('A entrada não pode superar o total do orçamento.');
    $d['totals']=['gross'=>round($gross,2),'discount'=>$discount,'net'=>$net,'cost'=>$cost,'result'=>round($net-$cost,2),'margin'=>$net>0?round(($net-$cost)/$net*100,2):0];
    if (!$legacy) {
        $d['calculationVersion']=2; $d['rateSnapshots']=$snapshots;
        $d['totals']+=['itemDiscount'=>round($itemDiscount,2),'officialFees'=>round($fees,2),'repassedFees'=>round($repassed,2)];
    }
}
