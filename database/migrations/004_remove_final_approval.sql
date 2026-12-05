-- Run once on an existing TicketingSystem database after migrations 001 and 003.
-- Existing Final Approval users become Admin users so their accounts remain usable.
UPDATE users SET role='admin' WHERE role='final_approval';

-- Tickets that had already passed Admin and were waiting for Final Approval now go to IT.
UPDATE tickets SET status='pending_it' WHERE status IN ('pending_final','pending_parts_final');

-- Old parts requests waiting for Final Approval are returned to IT for follow-up.
UPDATE parts_requests SET status='returned_to_it' WHERE status='pending_final';

ALTER TABLE users
 MODIFY role ENUM('end_user','department_head','admin','it','superuser') NOT NULL DEFAULT 'end_user';

ALTER TABLE tickets
 MODIFY status ENUM('pending_department','pending_admin','pending_it','in_progress','pending_parts_admin','pending_parts_department','pending_parts_fulfilment','rejected','closed') NOT NULL DEFAULT 'pending_department';

ALTER TABLE parts_requests
 MODIFY status ENUM('pending_department','pending_admin','approved_waiting_fulfilment','returned_to_it') NOT NULL DEFAULT 'pending_admin';
