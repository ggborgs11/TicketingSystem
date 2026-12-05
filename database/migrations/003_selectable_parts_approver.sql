-- Run once on an existing TicketingSystem database.
ALTER TABLE tickets MODIFY status ENUM('pending_department','pending_admin','pending_final','pending_it','in_progress','pending_parts_department','pending_parts_admin','pending_parts_final','pending_parts_fulfilment','rejected','closed') NOT NULL DEFAULT 'pending_department';
ALTER TABLE parts_requests MODIFY status ENUM('pending_department','pending_admin','pending_final','approved_waiting_fulfilment','returned_to_it') NOT NULL DEFAULT 'pending_admin';
