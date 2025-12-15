<?php
if (!defined('ABSPATH')) {
    exit;
}

class CTRW_Review_Model {

    private $wpdb;
    private $table;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'customer_reviews';
    }

    public function get_reviews_by_status($status) {
        if (strtolower($status) === 'all') {
            return $this->wpdb->get_results("SELECT * FROM $this->table ORDER BY created_at DESC");
        } else {
            return $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM $this->table WHERE status = %s ORDER BY created_at DESC", strtolower($status)));
        }
    }

    public function get_review_counts() {
        $counts = [
            'all'      => 0,
            'approved' => 0,
            'reject'   => 0,
            'pending'  => 0,
            'trash'    => 0,
        ];

        $query = "SELECT status, COUNT(*) as count FROM $this->table GROUP BY status";
        $results = $this->wpdb->get_results($query);

        if ($results) {
            foreach ($results as $row) {
                // Ensure status key is lowercase for consistency
                $status_key = strtolower($row->status);
                if (isset($counts[$status_key])) {
                    $counts[$status_key] = $row->count;
                }
            }
        }

        $counts['all'] = array_sum($counts);

        return $counts;
    }

    public function get_average_rating() {
        $query = "SELECT AVG(rating) as average_rating FROM $this->table WHERE status = 'approved'";
        $result = $this->wpdb->get_var($query);
        
        return $result ? round($result, 1) : 0.0;
    }

    public function update_review_status($review_ids, $status) {
        if (empty($review_ids)) return;
        
        $placeholders = implode(',', array_fill(0, count($review_ids), '%d'));
        
        $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE $this->table SET status = %s WHERE id IN ($placeholders)",
                array_merge([$status], $review_ids)
            )
        );
    }

    public function import_reviews_from_site_reviews_plugin() {
        $site_reviews = $this->wpdb->get_results(
            "SELECT ID, post_date, post_content, post_title
             FROM {$this->wpdb->posts} 
             WHERE post_type = 'site-review'"
        );

        $imported = 0;
        
        if ($site_reviews) {
            foreach ($site_reviews as $review) {
                $glsr_rating = $this->wpdb->get_row(
                    $this->wpdb->prepare(
                        "SELECT name, rating, email FROM {$this->wpdb->prefix}glsr_ratings WHERE review_id = %d LIMIT 1",
                        $review->ID
                    ),
                    ARRAY_A
                );

                $data = [
                    'name' => $glsr_rating['name'] ?? '',
                    'rating' => $glsr_rating['rating'] ?? 0,
                    'email' => $glsr_rating['email'] ?? ''
                ];

                 $review_data = [
                    'name' => sanitize_text_field($data['name']),
                    'email' => sanitize_email($data['email']),
                    'phone' => '',
                    'website' => '',
                    'city' => '',
                    'state' => '',
                    'rating' => intval($data['rating']),
                    'title' => sanitize_text_field($review->post_title),
                    'comment' => wp_kses_post($review->post_content),
                    'status' => 'approved',
                    'positionid' => 0,
                    'created_at' => $review->post_date
                ];
                
                if ($this->ctrw_add_review($review_data)) {
                    $imported++;
                }
            }
        }
        
        return $imported;
    }

    public function import_reviews_from_wp_customer_reviews() {
        $review_post_ids = $this->wpdb->get_col(
            "SELECT DISTINCT post_id FROM {$this->wpdb->postmeta} WHERE meta_key = 'wpcr3_review_post'"
        );

        $imported = 0;

        if ($review_post_ids) {
            foreach ($review_post_ids as $post_id) {
                $postID  = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_post' LIMIT 1", $post_id));
                $name    = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_name' LIMIT 1", $post_id));
                $email   = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_email' LIMIT 1", $post_id));
                $rating  = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_rating' LIMIT 1", $post_id));
                $title   = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_title' LIMIT 1", $post_id));
                $website = $this->wpdb->get_var($this->wpdb->prepare("SELECT meta_value FROM {$this->wpdb->postmeta} WHERE post_id = %d AND meta_key = 'wpcr3_review_website' LIMIT 1", $post_id));

                $post_data = $this->wpdb->get_row(
                    $this->wpdb->prepare(
                        "SELECT post_date, post_content FROM {$this->wpdb->posts} WHERE ID = %d LIMIT 1",
                        $post_id
                    )
                );

                if ($post_data) {
                    $data = [
                        'name' => sanitize_text_field($name),
                        'email' => sanitize_email($email),
                        'phone' => '',
                        'website' => esc_url_raw($website),
                        'city' => '',
                        'state' => '',
                        'title' => sanitize_text_field($title), 
                        'comment' => wp_kses_post($post_data->post_content),
                        'rating' => intval($rating),
                        'status' => 'approved',
                        'positionid' => intval($postID),
                        'created_at' => $post_data->post_date
                    ];

                    if ($this->ctrw_add_review($data)) {
                        $imported++;
                    }
                }
            }
        }

        return $imported;
    }

    public function delete_reviews($review_ids) {
        if (empty($review_ids)) return;
        
        $placeholders = implode(',', array_fill(0, count($review_ids), '%d'));
        
        $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM $this->table WHERE id IN ($placeholders)",
                $review_ids
            )
        );
    }

    public function ctrw_add_review($data) {
        return $this->wpdb->insert($this->table, $data);
    }

    public function get_reviews($status = 'approved') {
        return $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE status = %s ORDER BY created_at DESC", $status));
    }

    /**
     * Get a single review by its ID.
     */
    public function get_review_by_id($id) {
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM $this->table WHERE id = %d", $id));
    }

    /**
     * Get all reviews assigned to a specific post/page ID.
     */
    public function get_reviews_by_positionid($positionid) {
        return $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE positionid = %d ORDER BY created_at DESC", $positionid));
    }

    public function get_review_count_by_positionid($positionid) {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT COUNT(*) FROM $this->table WHERE positionid = %d AND status = 'approved'", $positionid)
        );
        return (int) $count;
    }

    public function get_average_rating_by_positionid($positionid) {
        $avg = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT AVG(rating) FROM $this->table WHERE positionid = %d AND status = %s",
                $positionid,
                'approved'
            )
        );
        return $avg !== null ? round((float)$avg, 2) : 0;
    }

    public function update_review($id, $data) {
        return $this->wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function delete_review($id) {
        return $this->wpdb->delete($this->table, ['id' => $id]);
    }

    public function check_replace_woocommerce_reviews() {
        $setting = get_option('customer_reviews_settings');
        if (!empty($setting['replace_woocommerce_reviews'])) {
            return true;
        }
        return false;
    }

    public function get_review_count_by_status($status) {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT COUNT(*) FROM $this->table WHERE status = %s", $status)
        );
        return (int) $count;
    }
}