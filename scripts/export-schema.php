<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
$tables=['clients','users','login_attempts','audit_log','research_reviews','files','documents','tasks','diary','families','applicantdata','intakedata','leads','messages','payments','templates','reports','services','suppliers','quotes','researchpending','researchfindings','alerts','expenses','shipments','exchangerates'];
echo "SET NAMES utf8mb4;\n";
foreach($tables as $table){$row=query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);echo $row[1].";\n\n";}
