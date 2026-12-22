<?php
/** Read and filter admin activity logs for admin reporting. */
function getAdminActionLogs(PDO $pdo, array $filters = []): array
{
    $where=['1=1']; $params=[];
    if (!empty($filters['admin_id'])) { $where[]='l.admin_id = :admin_id'; $params[':admin_id']=(int)$filters['admin_id']; }
    if (!empty($filters['admin_search'])) { $where[]='(u.username LIKE :admin_search1 OR u.full_name LIKE :admin_search2 OR u.email LIKE :admin_search3 OR CAST(l.admin_id AS CHAR) = :admin_id_search)'; $params[':admin_search1']='%'.$filters['admin_search'].'%'; $params[':admin_search2']=$params[':admin_search1']; $params[':admin_search3']=$params[':admin_search1']; $params[':admin_id_search']=$filters['admin_search']; }
    if (!empty($filters['action'])) { $where[]='l.action = :action'; $params[':action']=$filters['action']; }
    if (!empty($filters['product_id'])) { $where[]='l.product_id = :product_id'; $params[':product_id']=(int)$filters['product_id']; }
    if (!empty($filters['from_date'])) { $where[]='l.created_at >= :from_date'; $params[':from_date']=$filters['from_date'].' 00:00:00'; }
    if (!empty($filters['to_date'])) { $where[]='l.created_at < DATE_ADD(:to_date, INTERVAL 1 DAY)'; $params[':to_date']=$filters['to_date']; }
    $clause=implode(' AND ',$where); $count=$pdo->prepare("SELECT COUNT(*) FROM admin_action_logs l LEFT JOIN users u ON l.admin_id=u.id WHERE $clause"); $count->execute($params);
    $limit=max(1,min(10000,(int)($filters['limit']??50))); $page=max(1,(int)($filters['page']??1));
    $stmt=$pdo->prepare("SELECT l.id,l.admin_id,l.action,l.product_id,l.details,l.ip_address,l.created_at,u.username AS admin_username,u.full_name,p.title AS product_title FROM admin_action_logs l LEFT JOIN users u ON l.admin_id=u.id LEFT JOIN products p ON l.product_id=p.id WHERE $clause ORDER BY l.created_at DESC,l.id DESC LIMIT :limit OFFSET :offset");
    foreach($params as $key=>$value)$stmt->bindValue($key,$value); $stmt->bindValue(':limit',$limit,PDO::PARAM_INT); $stmt->bindValue(':offset',($page-1)*$limit,PDO::PARAM_INT); $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function getAdminActionTypes(PDO $pdo): array { return $pdo->query('SELECT DISTINCT action FROM admin_action_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN) ?: []; }
function countAdminActionLogs(PDO $pdo, array $filters = []): int
{
    $where=['1=1']; $params=[];
    if (!empty($filters['admin_id'])) { $where[]='l.admin_id = :admin_id'; $params[':admin_id']=(int)$filters['admin_id']; }
    if (!empty($filters['admin_search'])) { $where[]='(u.username LIKE :q1 OR u.full_name LIKE :q2 OR u.email LIKE :q3 OR CAST(l.admin_id AS CHAR)=:idq)'; $params[':q1']='%'.$filters['admin_search'].'%'; $params[':q2']=$params[':q1']; $params[':q3']=$params[':q1']; $params[':idq']=$filters['admin_search']; }
    if (!empty($filters['action'])) { $where[]='l.action = :action'; $params[':action']=$filters['action']; }
    if (!empty($filters['product_id'])) { $where[]='l.product_id = :product_id'; $params[':product_id']=(int)$filters['product_id']; }
    if (!empty($filters['from_date'])) { $where[]='l.created_at >= :from_date'; $params[':from_date']=$filters['from_date'].' 00:00:00'; }
    if (!empty($filters['to_date'])) { $where[]='l.created_at < DATE_ADD(:to_date, INTERVAL 1 DAY)'; $params[':to_date']=$filters['to_date']; }
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM admin_action_logs l LEFT JOIN users u ON l.admin_id=u.id WHERE '.implode(' AND ',$where)); $stmt->execute($params); return (int)$stmt->fetchColumn();
}
