<?php
/**
 * Agreement Clauses CRUD
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olama_Reg_Agreement_Clauses {

    /**
     * Add a clause
     */
    public static function add( int $agreement_id, string $text, int $sort_order = 0 ): int|false {
        $period = Olama_Reg_Fiscal_Year::guard( 'agreement', $agreement_id );
        if ( is_wp_error( $period ) ) return false;

        global $wpdb;
        $table = $wpdb->prefix . 'olama_agreement_clauses';

        $inserted = $wpdb->insert( $table, [
            'agreement_id' => $agreement_id,
            'clause_text'  => $text,
            'sort_order'   => $sort_order,
        ] );

        if ( $inserted ) {
            return (int) $wpdb->insert_id;
        }
        return false;
    }

    /**
     * Update a clause
     */
    public static function update( int $id, string $text ): bool {
        $period = Olama_Reg_Fiscal_Year::guard( 'clause', $id );
        if ( is_wp_error( $period ) ) return false;

        global $wpdb;
        $table = $wpdb->prefix . 'olama_agreement_clauses';

        $updated = $wpdb->update( $table, [ 'clause_text' => $text ], [ 'id' => $id ] );
        return $updated !== false;
    }

    /**
     * Delete a clause
     */
    public static function delete( int $id ): bool {
        $period = Olama_Reg_Fiscal_Year::guard( 'clause', $id );
        if ( is_wp_error( $period ) ) return false;

        global $wpdb;
        $table = $wpdb->prefix . 'olama_agreement_clauses';

        $deleted = $wpdb->delete( $table, [ 'id' => $id ] );
        return $deleted !== false;
    }

    /**
     * Update sort order for multiple clauses
     */
    public static function reorder( array $ordered_ids ): void {
        global $wpdb;
        $table = $wpdb->prefix . 'olama_agreement_clauses';

        foreach ($ordered_ids as $id) {
            if (is_wp_error(Olama_Reg_Fiscal_Year::guard('clause',(int)$id))) return;
        }
        $order = 1;
        foreach ( $ordered_ids as $id ) {
            $wpdb->update( $table, [ 'sort_order' => $order ], [ 'id' => (int) $id ] );
            $order++;
        }
    }

    /**
     * Get all clauses for an agreement
     */
    public static function get_by_agreement( int $agreement_id ): array {
        global $wpdb;
        $table = $wpdb->prefix . 'olama_agreement_clauses';
        
        return $wpdb->get_results( $wpdb->prepare( 
            "SELECT * FROM {$table} WHERE agreement_id = %d ORDER BY sort_order ASC, id ASC", 
            $agreement_id 
        ) );
    }
}
