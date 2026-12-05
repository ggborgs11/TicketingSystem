<?php
function parts_history(PDO $pdo,int $ticketId,int $userId,string $action,string $remarks,string $from,string $to):void {
 $s=$pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)');
 $s->execute([$ticketId,$userId,$action,$remarks,$from,$to]);
}
if($page==='parts_request' && $_SERVER['REQUEST_METHOD']==='POST'){
 require_role(['it']); $ticketId=(int)($_POST['ticket_id']??0); $item=trim($_POST['item_name']??''); $spec=trim($_POST['specification']??''); $reason=trim($_POST['reason']??''); $recommendation=trim($_POST['it_recommendation']??''); $qty=(int)($_POST['quantity']??1); $approver=$_POST['approval_role']??''; $unitRaw=trim($_POST['estimated_unit_cost']??''); $unit=($unitRaw!==''&&is_numeric($unitRaw)&&(float)$unitRaw>=0)?(float)$unitRaw:null; $total=$unit===null?null:$unit*$qty;
 if(!in_array($approver,['department_head','admin'],true)) redirect('index.php?page=ticket&id='.$ticketId.'&parts_error=1');
 $s=$pdo->prepare("SELECT * FROM tickets WHERE id=? AND status IN ('pending_it','in_progress')"); $s->execute([$ticketId]); $t=$s->fetch();
 if(!$t||$item===''||$reason===''||$qty<1||($approver==='department_head'&&empty($t['department_id']))) redirect('index.php?page=ticket&id='.$ticketId.'&parts_error=1');
 $requestStatus=$approver==='department_head'?'pending_department':'pending_admin'; $ticketStatus=$approver==='department_head'?'pending_parts_department':'pending_parts_admin';
 $pdo->beginTransaction(); try{
  $s=$pdo->prepare("INSERT INTO parts_requests (ticket_id,requested_by,item_name,specification,quantity,reason,estimated_unit_cost,estimated_total_cost,it_recommendation,status) VALUES (?,?,?,?,?,?,?,?,?,?)");
  $s->execute([$ticketId,$me['id'],$item,$spec,$qty,$reason,$unit,$total,$recommendation,$requestStatus]); $requestId=(int)$pdo->lastInsertId();
  $pdo->prepare("UPDATE tickets SET status=?,closed_at=NULL WHERE id=?")->execute([$ticketStatus,$ticketId]);
  parts_history($pdo,$ticketId,(int)$me['id'],'parts_request_submitted',"Parts request #{$requestId}: {$item} (Qty {$qty}). Approval requested from {$approver}. {$reason}",$t['status'],$ticketStatus);
  notify_role($pdo,$approver,$approver==='department_head'?(int)$t['department_id']:null,$ticketId,'Parts approval required',ticket_ref($ticketId).' has a parts request awaiting your approval.'); $pdo->commit();
 }catch(Throwable $e){$pdo->rollBack();throw $e;} redirect('index.php?page=ticket&id='.$ticketId);
}
if($page==='parts_decision' && $_SERVER['REQUEST_METHOD']==='POST'){
 require_role(['department_head','admin']); $requestId=(int)($_POST['request_id']??0); $decision=$_POST['decision']??''; $remarks=trim($_POST['remarks']??'');
 $s=$pdo->prepare('SELECT pr.*,t.status ticket_status,t.requester_id,t.department_id FROM parts_requests pr JOIN tickets t ON t.id=pr.ticket_id WHERE pr.id=?'); $s->execute([$requestId]); $pr=$s->fetch();
 if(!$pr){http_response_code(404);exit('Parts request not found.');}
 $isDept=$role==='department_head'&&$pr['status']==='pending_department'&&$pr['ticket_status']==='pending_parts_department'&&(int)$pr['department_id']===(int)$me['department_id'];
 $isAdmin=$role==='admin'&&$pr['status']==='pending_admin'&&$pr['ticket_status']==='pending_parts_admin';
 if((!$isDept&&!$isAdmin)||!in_array($decision,['approve','reject'],true)||($decision==='reject'&&$remarks==='')) redirect('index.php?page=ticket&id='.$pr['ticket_id']);
 $pdo->beginTransaction();try{
  $from=$pr['ticket_status'];$col=$isDept?'final_remarks':'admin_remarks';
  $pdo->prepare("UPDATE parts_requests SET status='returned_to_it',{$col}=? WHERE id=?")->execute([$remarks,$requestId]);
  $pdo->prepare("UPDATE tickets SET status='pending_it' WHERE id=?")->execute([$pr['ticket_id']]);
  $action=$decision==='approve'?'parts_request_approved':'parts_request_rejected'; parts_history($pdo,(int)$pr['ticket_id'],(int)$me['id'],$action,($decision==='approve'?'Approved. ':'Rejected / returned. ').$remarks,$from,'pending_it');
  $title=$decision==='approve'?'Parts request approved – returned to IT':'Parts request returned to IT';
  notify_role($pdo,'it',null,(int)$pr['ticket_id'],$title,ticket_ref((int)$pr['ticket_id']).' decision: '.$decision.'. '.$remarks);
  notify_user($pdo,(int)$pr['requested_by'],(int)$pr['ticket_id'],$title,ticket_ref((int)$pr['ticket_id']).' decision: '.$decision.'. '.$remarks);$pdo->commit();
 }catch(Throwable $e){$pdo->rollBack();throw $e;}redirect('index.php?page=ticket&id='.$pr['ticket_id']);
}
function render_parts_panel(PDO $pdo,array $ticket,array $me):void{
 $role=$me['role'];$id=(int)$ticket['id'];$s=$pdo->prepare('SELECT pr.*,u.full_name requester_name FROM parts_requests pr JOIN users u ON u.id=pr.requested_by WHERE pr.ticket_id=? ORDER BY pr.created_at DESC');$s->execute([$id]);$requests=$s->fetchAll();
 echo '<h2>Parts / Replacement Requests</h2>';
 if($role==='it'&&in_array($ticket['status'],['pending_it','in_progress'],true)){
  echo '<details class="panel"><summary><b>Return ticket for parts approval</b></summary><form method="post" action="index.php?page=parts_request" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>Part / equipment name<input name="item_name" maxlength="180" required></label><label>Specification / model<textarea name="specification" rows="2"></textarea></label><label>Quantity<input type="number" name="quantity" min="1" value="1" required></label><label>Reason / justification<textarea name="reason" required rows="3"></textarea></label><label>Quotation / estimated unit cost<input type="number" name="estimated_unit_cost" min="0" step="0.01"></label><label>IT recommendation<textarea name="it_recommendation" rows="3"></textarea></label><label>Send approval request to<select name="approval_role" required><option value="">Select approver</option><option value="department_head">Department Head</option><option value="admin">Admin</option></select></label><button>Return ticket for approval</button></form></details>';
 }
 if(!$requests){echo '<p class="muted">No parts or replacement requests for this ticket.</p>';return;}
 foreach($requests as $r){
  echo '<div class="panel"><p><b>'.e($r['item_name']).'</b> · Qty '.(int)$r['quantity'].' · '.e(status_label($r['status'])).'</p>';
  if($r['specification'])echo '<p><b>Specification:</b> '.nl2br(e($r['specification'])).'</p>';
  echo '<p><b>Reason:</b> '.nl2br(e($r['reason'])).'</p>';
  if($r['estimated_total_cost']!==null)echo '<p><b>Estimated total:</b> '.number_format((float)$r['estimated_total_cost'],2).'</p>';
  if($r['it_recommendation'])echo '<p><b>IT recommendation:</b> '.nl2br(e($r['it_recommendation'])).'</p>';
  if($r['admin_remarks'])echo '<p><b>Admin remarks:</b> '.nl2br(e($r['admin_remarks'])).'</p>';
  if($r['final_remarks'])echo '<p><b>Department Head remarks:</b> '.nl2br(e($r['final_remarks'])).'</p>';
  $canDept=$role==='department_head'&&$r['status']==='pending_department'&&(int)$ticket['department_id']===(int)$me['department_id'];$canAdmin=$role==='admin'&&$r['status']==='pending_admin';
  if($canDept||$canAdmin)echo '<form method="post" action="index.php?page=parts_decision" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="request_id" value="'.$r['id'].'"><label>Remarks (required for rejection)<textarea name="remarks"></textarea></label><button name="decision" value="approve">Approve and return to IT</button><button class="danger" name="decision" value="reject">Reject / return to IT</button></form>';
  echo '</div>';
 }
}
