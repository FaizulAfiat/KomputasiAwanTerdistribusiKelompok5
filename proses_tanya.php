<?php
require_once __DIR__ . '/services/qna_service.php';

$ctx = qna_bootstrap();
qna_handle_question_submit($ctx, 'form-tanya.php?status=sukses', 'form-tanya.php');
