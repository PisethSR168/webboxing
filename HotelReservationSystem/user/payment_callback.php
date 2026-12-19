<?php
http_response_code(409);header('Content-Type: application/json');echo json_encode(['success'=>false,'status'=>'pending','message'=>'Manual hotel approval is enabled. Manager or Staff must verify the bank payment.']);
