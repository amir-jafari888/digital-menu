<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/app/bootstrap.php';

use App\Core\TenantContext;
use App\Services\SecureDocumentService;

try {
    $context=TenantContext::resolve(
        (int)getenv('SECURE_TEST_USER_ID'),
        (int)getenv('SECURE_TEST_TENANT_ID'),
        (int)getenv('SECURE_TEST_BRANCH_ID'),
        (int)getenv('SECURE_TEST_PRODUCT_ID')
    );
    $documents=new SecureDocumentService();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $subjectId=isset($_POST['subject_id'])?(int)$_POST['subject_id']:(int)getenv('SECURE_TEST_SUBJECT_ID');
        $id=$documents->upload($context,'booking',$subjectId,$_FILES['document']??[]);
        header('Content-Type: application/json');
        echo json_encode(['document_id'=>$id],JSON_THROW_ON_ERROR);
        return;
    }
    if($_SERVER['REQUEST_METHOD']==='GET'){
        $document=$documents->resolveForDownload($context,(int)($_GET['document_id']??0));
        header('Content-Type: '.$document['mime']);
        header('Content-Length: '.(string)$document['size']);
        header('Content-Disposition: attachment; filename="'.str_replace('"','',basename($document['name'])).'"');
        readfile($document['path']);
        return;
    }
    http_response_code(405);
} catch(Throwable $error) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error'=>$error->getMessage()],JSON_UNESCAPED_UNICODE);
}
