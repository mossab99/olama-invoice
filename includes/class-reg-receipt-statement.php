<?php
defined( 'ABSPATH' ) || exit;

/** All school years, without adding the annual carry-forward a second time. */
final class Olama_Reg_Receipt_Statement {
    public static function current( string $uid ): ?object {
        global $wpdb;
        if ( $uid === '' || str_starts_with( $uid, 'CUST-' ) ) {
            return null;
        }

        // Same net billing rules as the family card. Settlements are separate.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT i.id, i.invoice_number, i.discount, COALESCE(NULLIF(i.study_year,''), y.year_name) AS school_year,
                i.total + COALESCE((SELECT SUM(CASE a.type WHEN 'credit' THEN -a.amount WHEN 'debit' THEN a.amount ELSE 0 END)
                    FROM {$wpdb->prefix}olama_invoice_adjustments a
                    WHERE a.invoice_id = i.id AND a.status = 'issued'), 0) AS total,
                (SELECT GROUP_CONCAT(DISTINCT d.description) FROM {$wpdb->prefix}olama_invoice_items d
                    WHERE d.invoice_id = i.id) AS description
             FROM {$wpdb->prefix}olama_invoices i
             LEFT JOIN {$wpdb->prefix}olama_academic_years y ON y.id = i.academic_year_id
             WHERE i.family_uid = %s AND i.status NOT IN ('draft','cancelled')
             ORDER BY i.issue_date, i.id", $uid
        ), OBJECT_K );
        if ( $wpdb->last_error ) {
            return null;
        }

        $payments = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.id, p.payment_no, p.invoice_id, p.payment_date, p.method, p.amount
             FROM {$wpdb->prefix}olama_payments p
             INNER JOIN {$wpdb->prefix}olama_invoices i ON i.id = p.invoice_id
             WHERE p.family_uid = %s AND i.family_uid = %s AND i.status NOT IN ('draft','cancelled')
               AND (p.status IS NULL OR p.status IN ('','posted','reversed'))
             ORDER BY p.payment_date, p.id", $uid, $uid
        ) );
        if ( $wpdb->last_error ) {
            return null;
        }

        $paid = [];
        foreach ( $payments as $p ) {
            $paid[$p->invoice_id] = ($paid[$p->invoice_id] ?? 0) + (int) round( $p->amount * 100 );
        }
        $total = $net = 0;
        foreach ( $rows as $row ) {
            $amount = (int) round( $row->total * 100 );
            $received = $paid[$row->id] ?? 0;
            $row->paid = $received / 100;
            $row->balance = ($amount - $received) / 100;
            $total += $amount;
            $net += $received;
        }
        return (object) [
            'uid' => $uid, 'as_of' => current_time( 'mysql' ), 'historical' => false,
            'invoices' => (object) $rows, 'payments' => $payments,
            'total' => $total / 100, 'paid' => $net / 100, 'balance' => ($total - $net) / 100,
        ];
    }

    /** Called inside the posting transaction, including confirmations and reversals. */
    public static function capture( int $id, string $uid ): bool {
        global $wpdb;
        if ( $uid === '' || str_starts_with( $uid, 'CUST-' ) ) {
            return true;
        }
        $statement = self::current( $uid );
        if ( ! $statement ) {
            return false;
        }
        foreach ( $statement->payments as $p ) {
            if ( (int) $p->id === $id ) {
                $statement->items = $wpdb->get_results( $wpdb->prepare(
                    "SELECT description, quantity, line_total FROM {$wpdb->prefix}olama_invoice_items WHERE invoice_id = %d ORDER BY id",
                    $p->invoice_id
                ) );
                if ( $wpdb->last_error ) {
                    return false;
                }
                break;
            }
        }
        if ( ! isset( $statement->items ) ) {
            return false;
        }
        $statement->historical = true;
        $json = wp_json_encode( $statement, JSON_UNESCAPED_UNICODE );
        return $json && $wpdb->insert( $wpdb->prefix . 'olama_receipt_statements', [
            'payment_id' => $id, 'statement_json' => $json,
        ] );
    }

    public static function for_payment( object $payment ): ?object {
        global $wpdb;
        $uid = (string) $payment->family_uid;
        if ( $uid === '' || str_starts_with( $uid, 'CUST-' ) ) {
            return null;
        }
        $saved = json_decode( (string) $wpdb->get_var( $wpdb->prepare(
            "SELECT statement_json FROM {$wpdb->prefix}olama_receipt_statements WHERE payment_id = %d",
            $payment->id
        ) ) );
        return ($saved->uid ?? null) === $uid ? $saved : self::current( $uid );
    }

    public static function for_settlement( string $reference ): ?object {
        $family = Olama_Reg_Core_Gateway::family( $reference );
        return $family ? self::current( (string) $family->family_uid ) : null;
    }
}
