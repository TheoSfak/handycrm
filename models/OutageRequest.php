<?php
/**
 * Power outage request (Αίτηση Διακοπής)
 */
class OutageRequest extends BaseModel {
    protected $table = 'outage_requests';

    public function latest(): array {
        return $this->db->fetchAll("SELECT * FROM {$this->table} ORDER BY date_from DESC, id DESC");
    }
}
