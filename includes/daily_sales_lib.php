<?php

require_once DIR_URL . "includes/payment_lib.php";
require_once DIR_URL . "includes/report_lib.php";

function daily_sales_ensure_schema($con) {
    $sql = "CREATE TABLE IF NOT EXISTS daily_cash_close (
      id INT NOT NULL AUTO_INCREMENT,
      cash_date DATE NOT NULL,
      counted_cash DECIMAL(12,2) NULL,
      opening_cash DECIMAL(12,2) NULL,
      crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
      upd_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY uq_daily_cash_date (cash_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$con->query($sql)) {
        return $con->error;
    }
    return "";
}

function daily_sales_money($value) {
    return round((float) $value, 2);
}

function daily_sales_cash_in_range($con, $from, $to, $fromInclusive, $toInclusive) {
    $salesOpFrom = $fromInclusive ? ">=" : ">";
    $salesOpTo = $toInclusive ? "<=" : "<";
    $sales = 0.0;
    $receipts = 0.0;
    $payments = 0.0;

    if ($from !== "" || $to !== "") {
        $where = array("p.pay_mode = 'cash'");
        $types = "";
        $params = array();
        if ($from !== "") {
            $where[] = "h.bill_date $salesOpFrom ?";
            $types .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[] = "h.bill_date $salesOpTo ?";
            $types .= "s";
            $params[] = $to;
        }
        $sales = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(p.amount), 0) FROM sales_payments p JOIN sales_header h ON h.id = p.sales_id WHERE " . implode(" AND ", $where),
            $types,
            $params
        );

        $where = array("receive_through = 'cash'");
        $types = "";
        $params = array();
        if ($from !== "") {
            $where[] = "receipt_date $salesOpFrom ?";
            $types .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[] = "receipt_date $salesOpTo ?";
            $types .= "s";
            $params[] = $to;
        }
        $receipts = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE " . implode(" AND ", $where),
            $types,
            $params
        );

        $where = array("pay_through = 'cash'");
        $types = "";
        $params = array();
        if ($from !== "") {
            $where[] = "pay_date $salesOpFrom ?";
            $types .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[] = "pay_date $salesOpTo ?";
            $types .= "s";
            $params[] = $to;
        }
        $payments = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE " . implode(" AND ", $where),
            $types,
            $params
        );
    }

    return array(
        "sales" => daily_sales_money($sales),
        "receipts" => daily_sales_money($receipts),
        "payments" => daily_sales_money($payments),
        "net" => daily_sales_money($sales + $receipts - $payments),
    );
}

function daily_sales_books_before($con, $date) {
    return daily_sales_cash_in_range($con, "", $date, true, false);
}

function daily_sales_day_cash($con, $date) {
    $modes = array("cash" => 0.0, "card" => 0.0, "upi" => 0.0);
    $stmt = $con->prepare(
        "SELECT p.pay_mode, COALESCE(SUM(p.amount), 0) AS amount
         FROM sales_payments p
         JOIN sales_header h ON h.id = p.sales_id
         WHERE h.bill_date = ?
         GROUP BY p.pay_mode"
    );
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $mode = $row["pay_mode"];
            if (isset($modes[$mode])) {
                $modes[$mode] = daily_sales_money($row["amount"]);
            }
        }
    }

    $receipts = payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receipt_date = ? AND receive_through = 'cash'",
        "s",
        array($date)
    );
    $payments = payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE pay_date = ? AND pay_through = 'cash'",
        "s",
        array($date)
    );

    return array(
        "cash" => $modes["cash"],
        "card" => $modes["card"],
        "upi" => $modes["upi"],
        "total" => daily_sales_money($modes["cash"] + $modes["card"] + $modes["upi"]),
        "receipts" => daily_sales_money($receipts),
        "payments" => daily_sales_money($payments),
    );
}

function daily_sales_close_row($con, $date) {
    $stmt = $con->prepare("SELECT cash_date, counted_cash, opening_cash FROM daily_cash_close WHERE cash_date = ? LIMIT 1");
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function daily_sales_latest_counted_before($con, $date) {
    $stmt = $con->prepare("SELECT cash_date, counted_cash FROM daily_cash_close WHERE cash_date < ? AND counted_cash IS NOT NULL ORDER BY cash_date DESC LIMIT 1");
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function daily_sales_seed_row($con, $date) {
    $stmt = $con->prepare("SELECT cash_date, opening_cash FROM daily_cash_close WHERE cash_date <= ? AND opening_cash IS NOT NULL ORDER BY cash_date DESC LIMIT 1");
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function daily_sales_can_seed_opening($con, $date) {
    if (daily_sales_latest_counted_before($con, $date)) {
        return false;
    }
    $earlierSeed = $con->prepare("SELECT cash_date FROM daily_cash_close WHERE cash_date < ? AND opening_cash IS NOT NULL LIMIT 1");
    $earlierSeed->bind_param("s", $date);
    $earlierSeed->execute();
    if ($earlierSeed->get_result()->fetch_assoc()) {
        return false;
    }
    $books = daily_sales_books_before($con, $date);
    if (abs($books["net"]) >= 0.001) {
        $current = daily_sales_close_row($con, $date);
        return $current && $current["opening_cash"] !== null;
    }
    return true;
}

function daily_sales_opening($con, $date) {
    $counted = daily_sales_latest_counted_before($con, $date);
    if ($counted) {
        $after = daily_sales_cash_in_range($con, $counted["cash_date"], $date, false, false);
        return daily_sales_money((float) $counted["counted_cash"] + $after["net"]);
    }

    $seed = daily_sales_seed_row($con, $date);
    if ($seed) {
        if ($seed["cash_date"] === $date) {
            return daily_sales_money($seed["opening_cash"]);
        }
        $fromSeed = daily_sales_cash_in_range($con, $seed["cash_date"], $date, true, false);
        return daily_sales_money((float) $seed["opening_cash"] + $fromSeed["net"]);
    }

    $books = daily_sales_books_before($con, $date);
    return $books["net"];
}

function daily_sales_closing($opening, $day) {
    return daily_sales_money($opening + $day["cash"] + $day["receipts"] - $day["payments"]);
}

function daily_sales_shortage_excess($closing, $counted) {
    if ($counted === null || $counted === "") {
        return array("shortage" => null, "excess" => null);
    }
    $diff = daily_sales_money((float) $counted - (float) $closing);
    if ($diff < 0) {
        return array("shortage" => daily_sales_money(abs($diff)), "excess" => 0.0);
    }
    if ($diff > 0) {
        return array("shortage" => 0.0, "excess" => $diff);
    }
    return array("shortage" => 0.0, "excess" => 0.0);
}

function daily_sales_bills($con, $date) {
    $rows = array();
    $stmt = $con->prepare("SELECT id, bill_no, bill_date, bill_amount FROM sales_header WHERE bill_date = ? ORDER BY bill_no");
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function daily_sales_cash_payments($con, $date) {
    $rows = array();
    $stmt = $con->prepare(
        "SELECT v.id, v.voucher_no, v.pay_date, l.party_type, l.amount, l.particulars,
            s.supplier_name, e.name AS expense_name
         FROM payment_voucher_lines l
         JOIN payment_voucher v ON v.id = l.payment_id
         LEFT JOIN supplier_master s ON s.supp_id = l.supplier_id
         LEFT JOIN expense_master e ON e.id = l.expense_id
         WHERE v.pay_date = ? AND v.pay_through = 'cash'
         ORDER BY v.voucher_no, l.sno"
    );
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row["party_name"] = $row["party_type"] === "expense" ? (string) $row["expense_name"] : (string) $row["supplier_name"];
            $rows[] = $row;
        }
    }
    return $rows;
}

function daily_sales_save_close($con, $date, $countedCash, $openingCash, $canSeed) {
    $counted = purchase_money($countedCash);
    if ($counted === null) {
        return array("ok" => false, "error" => "Counted cash must be a number");
    }
    if ((float) $counted < 0) {
        return array("ok" => false, "error" => "Counted cash cannot be negative");
    }

    $opening = null;
    $existing = daily_sales_close_row($con, $date);
    if ($canSeed) {
        if ($openingCash !== "") {
            $opening = purchase_money($openingCash);
            if ($opening === null) {
                return array("ok" => false, "error" => "Opening cash must be a number");
            }
            if ((float) $opening < 0) {
                return array("ok" => false, "error" => "Opening cash cannot be negative");
            }
        } elseif ($existing && $existing["opening_cash"] !== null) {
            $opening = $existing["opening_cash"];
        }
    } elseif ($existing && $existing["opening_cash"] !== null) {
        $opening = $existing["opening_cash"];
    }

    if ($existing) {
        if ($opening === null) {
            $stmt = $con->prepare("UPDATE daily_cash_close SET counted_cash = ?, opening_cash = NULL WHERE cash_date = ?");
            $stmt->bind_param("ss", $counted, $date);
        } else {
            $stmt = $con->prepare("UPDATE daily_cash_close SET counted_cash = ?, opening_cash = ? WHERE cash_date = ?");
            $stmt->bind_param("sss", $counted, $opening, $date);
        }
    } elseif ($opening === null) {
        $stmt = $con->prepare("INSERT INTO daily_cash_close (cash_date, counted_cash, opening_cash) VALUES (?, ?, NULL)");
        $stmt->bind_param("ss", $date, $counted);
    } else {
        $stmt = $con->prepare("INSERT INTO daily_cash_close (cash_date, counted_cash, opening_cash) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $date, $counted, $opening);
    }
    if (!$stmt->execute()) {
        return array("ok" => false, "error" => "Could not save cash close");
    }
    return array("ok" => true, "error" => "");
}

function daily_sales_amount_label($value) {
    if ($value === null || $value === "") {
        return "";
    }
    return report_money($value);
}
