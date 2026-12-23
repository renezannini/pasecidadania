<?php
declare(strict_types=1);

/** Consulta a PTAX oficial do Banco Central e preserva a última cotação válida. */
function refreshExchangeRates(array $u): array {
    admin($u);
    if (!function_exists('curl_init')) fail('Consulta de câmbio indisponível neste ambiente. A última cotação válida foi preservada.',503);
    $end=new DateTimeImmutable('today'); $start=$end->modify('-10 days'); $saved=[]; $errors=[];
    foreach (['EUR','USD','GBP'] as $code) {
        $params="%40moeda='".$code."'&%40dataInicial='".$start->format('m-d-Y')."'&%40dataFinalCotacao='".$end->format('m-d-Y')."'&%24orderby=dataHoraCotacao%20desc&%24top=1&%24format=json";
        $url='https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/CotacaoMoedaPeriodo(moeda=@moeda,dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)?'.$params;
        $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'PASE-Gestao/1.0']);
        $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $error=curl_error($ch); curl_close($ch);
        if ($body===false||$status!==200) { $errors[$code]=$error?:'HTTP '.$status; continue; }
        try { $json=json_decode($body,true,32,JSON_THROW_ON_ERROR); $row=$json['value'][0]??null; } catch(Throwable) { $row=null; }
        $rate=(float)($row['cotacaoVenda']??0); if (!$row||$rate<=0) { $errors[$code]='Cotação indisponível.'; continue; }
        $id='rate_'.strtolower($code); $data=['id'=>$id,'code'=>$code,'rate'=>$rate,'source'=>'Banco Central do Brasil — PTAX venda','fetchedAt'=>(string)$row['dataHoraCotacao'],'status'=>'Atual'];
        query('INSERT INTO exchangerates(id,client_id,data) VALUES(?,NULL,?) ON DUPLICATE KEY UPDATE data=VALUES(data),version=version+1',[$id,encode($data)]); audit($u,'update','exchangeRates',$id); $saved[]=$data;
    }
    if (!$saved) fail('Não foi possível consultar o Banco Central. A última cotação válida foi preservada.',503);
    return ['rates'=>$saved,'errors'=>$errors];
}
