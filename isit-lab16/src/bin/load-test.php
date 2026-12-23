<?php
declare(strict_types=1);
require __DIR__.'/../tests/support.php';
$token=loginAs('anna');
api('GET','/api/areas',$token);
foreach ([1,4,16,64,200] as $c) {
    $latency=[];
    $errors=0;
    $start=hrtime(true);
    for ($sent=0;$sent<200;$sent+=$c) {
        $multi=curl_multi_init();
        $handles=[];
        for ($i=0;$i<min($c,200-$sent);$i++) {
            $ch=curl_init('http://127.0.0.1:8000/api/areas');
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>["Authorization: Bearer $token"]]);
            curl_multi_add_handle($multi,$ch);
            $handles[]=$ch;
        }
        do {
            curl_multi_exec($multi,$active);
            if ($active) curl_multi_select($multi,.2);
        } while ($active);
        foreach ($handles as $ch) {
            $latency[]=curl_getinfo($ch,CURLINFO_TOTAL_TIME)*1000;
            if (curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200) $errors++;
            curl_multi_remove_handle($multi,$ch);
        }
        curl_multi_close($multi);
    }
    sort($latency);
    printf("c=%d  %.1f req/s  p95 %.1f ms  errors %d\n",$c,200e9/(hrtime(true)-$start),$latency[189],$errors);
}
