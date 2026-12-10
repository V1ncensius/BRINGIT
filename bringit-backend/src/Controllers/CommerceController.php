<?php
// Premium, ELO, pembayaran sandbox, pemesanan jasa, ulasan, dan operasional penyedia.
class CommerceController
{
    private static function requireRole($roles)
    {
        $u = Auth::require(false);
        if (!in_array($u['role'], $roles, true)) Http::fail(403, 'Anda tidak memiliki akses ke fitur ini.');
        return $u;
    }

    private static function premium($teamId)
    {
        return Database::one("SELECT s.*,p.name plan_name,p.duration_days,p.price,p.features FROM subscriptions s JOIN subscription_plans p ON p.id=s.plan_id WHERE s.team_id=? AND s.status='active' AND s.end_date>=CURDATE() ORDER BY s.end_date DESC LIMIT 1", [$teamId]);
    }

    private static function providerView($p)
    {
        $u = Database::one('SELECT id,name,email,phone FROM users WHERE id=?', [$p['user_id']]);
        $sports = json_decode($p['specialization'], true); if (!is_array($sports)) $sports = [];
        $rating = Database::one('SELECT COALESCE(AVG(rating),0) rating,COUNT(*) review_count FROM service_reviews WHERE provider_id=? AND moderation_hidden=0', [$p['id']]);
        $slots = Database::all("SELECT s.id,s.available_date AS date,s.available_time AS time,s.duration FROM provider_slots s WHERE s.provider_id=? AND s.booking_id IS NULL AND s.available_date>=CURDATE() ORDER BY s.available_date,s.available_time", [$p['id']]);
        return ['id'=>(int)$p['id'],'user_id'=>(int)$p['user_id'],'type'=>$p['service_type'],'name'=>$u['name']??'', 'email'=>$u['email']??'', 'phone'=>$u['phone']??'', 'initials'=>P::initials($u['name']??''), 'city'=>$p['city'],'rate'=>(int)$p['rate'],'unit'=>$p['service_type']==='referee'?'laga':'sesi','specialization'=>$sports,'license'=>$p['license'],'experience_years'=>(int)$p['experience_years'],'duration'=>$p['duration'],'package'=>$p['package_description'],'delivery'=>$p['delivery'],'portfolio'=>$p['portfolio'],'bio'=>$p['bio'],'verification_status'=>$p['verification_status'],'verification_note'=>$p['verification_note'],'rating'=>round((float)($rating['rating']??0),1),'review_count'=>(int)($rating['review_count']??0),'slots'=>array_map(function($s){$s['id']=(int)$s['id'];$s['duration']=(int)$s['duration'];return $s;},$slots)];
    }

    private static function bookingView($b)
    {
        $p = Database::one('SELECT p.*,u.name provider_name FROM provider_profiles p JOIN users u ON u.id=p.user_id WHERE p.id=?', [$b['provider_id']]);
        $t = Database::one('SELECT team_name FROM teams WHERE id=?', [$b['team_id']]);
        $review = Database::one('SELECT id,rating,comment,created_at FROM service_reviews WHERE booking_id=?', [$b['id']]);
        $commission = Database::one("SELECT setting_value FROM app_settings WHERE setting_key='provider_commission'");
        $fee = Database::one("SELECT setting_value FROM app_settings WHERE setting_key='team_fee'");
        $net = (int)$b['price'] - (int)round((int)$b['price'] * (float)($commission['setting_value']??10) / 100);
        $teamFee = (int)round((int)$b['price'] * (float)($fee['setting_value']??5) / 100);
        $responseDeadline = null;
        if ($b['status'] === 'pending' && !empty($b['created_at'])) {
            $responseDeadline = (new DateTimeImmutable($b['created_at'], new DateTimeZone('Asia/Jakarta')))->modify('+' . WorkflowDeadlines::PROVIDER_RESPONSE_HOURS . ' hours')->format(DateTimeInterface::ATOM);
        }
        return ['id'=>(int)$b['id'],'code'=>$b['code'],'provider_id'=>(int)$b['provider_id'],'team_id'=>(int)$b['team_id'],'match_id'=>$b['match_id']?(int)$b['match_id']:null,'match_label'=>$b['match_label'],'date'=>$b['booking_date'],'time'=>$b['booking_time'],'duration'=>(int)$b['duration'],'location'=>$b['location'],'sport'=>$b['sport_name']??'Futsal','price'=>(int)$b['price'],'status'=>$b['status'],'created_at'=>$b['created_at'],'response_deadline_at'=>$responseDeadline,'provider_type'=>$p['service_type']??null,'provider_name'=>$p['provider_name']??null,'team_name'=>$t['team_name']??null,'net'=>$net,'fee'=>$teamFee,'total'=>(int)$b['price']+$teamFee,'review'=>$review];
    }

    public static function plans() { return Database::all('SELECT id,name,price,duration_days,active,features FROM subscription_plans WHERE active=1 ORDER BY price'); }
    public static function subscription()
    {
        $u=self::requireRole(['team']); $t=Auth::team(); $s=self::premium($t['id']);
        if (!$s) return null;
        return ['id'=>(int)$s['id'],'team_id'=>(int)$s['team_id'],'plan_id'=>(int)$s['plan_id'],'start_date'=>$s['start_date'],'end_date'=>$s['end_date'],'status'=>$s['status'],'plan'=>['id'=>(int)$s['plan_id'],'name'=>$s['plan_name'],'price'=>(int)$s['price'],'duration_days'=>(int)$s['duration_days'],'features'=>$s['features']]];
    }

    public static function checkout()
    {
        self::requireRole(['team']); $t=Auth::team(); $b=Http::body();
        if (($b['type']??'subscription')!=='subscription') Http::fail(422,'Jenis checkout tidak dikenal.');
        if (self::premium($t['id'])) Http::fail(409,'Premium Anda masih aktif.');
        $plan=Database::one('SELECT * FROM subscription_plans WHERE id=? AND active=1',[(int)($b['plan_id']??0)]); if(!$plan) Http::fail(404,'Paket tidak ditemukan.');
        // UC-07: transaksi yang ditinggalkan sebelum selesai dapat dilanjutkan, bukan dibuat ulang.
        $resumed=self::resumePendingSubscription($t['id'],(int)$plan['id']); if($resumed) return $resumed;
        $code='TX-'.strtoupper(bin2hex(random_bytes(5)));
        Database::run("INSERT INTO payments (code,booking_type,booking_code,team_id,user_label,amount,method,status,plan_id,gateway,gateway_order_id) VALUES (?,'subscription',?,?,?,?,?,'pending',?,'midtrans',?)",[$code,$plan['name'],$t['id'],$t['team_name'],(int)$plan['price'],'Midtrans Snap',$plan['id'],$code]);
        $payment=Database::one('SELECT * FROM payments WHERE id=?',[Database::lastId()]);
        return self::startMidtrans($payment);
    }

    /** Lanjutkan checkout Premium yang masih pending untuk paket yang sama (UC-07 pengecualian 3). */
    private static function resumePendingSubscription($teamId, $planId)
    {
        $pending = Database::one("SELECT * FROM payments WHERE team_id=? AND booking_type='subscription' AND plan_id=? AND status='pending' AND gateway='midtrans' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1", [(int) $teamId, (int) $planId]);
        if (!$pending) return null;
        try { $remote = MidtransGateway::status($pending['gateway_order_id']); }
        catch (Throwable $error) { return null; }
        if ((int) ($remote['_http_status'] ?? 0) === 404) return self::startMidtrans($pending);
        $pending = self::applyMidtransStatus($pending, $remote);
        if ($pending['status'] === 'pending' && !empty($pending['gateway_redirect_url'])) {
            return ['payment' => self::paymentView($pending), 'redirect_url' => $pending['gateway_redirect_url'], 'resumed' => true];
        }
        if ($pending['status'] === 'success') Http::fail(409, 'Pembayaran sebelumnya sudah berhasil. Premium Anda aktif.');
        return null;
    }

    private static function paymentView($p) { return ['id'=>(int)$p['id'],'code'=>$p['code'],'booking_type'=>$p['booking_type'],'booking_code'=>$p['booking_code'],'team_id'=>$p['team_id']?(int)$p['team_id']:null,'user_label'=>$p['user_label'],'amount'=>(int)$p['amount'],'method'=>$p['method'],'status'=>$p['status'],'gateway'=>$p['gateway']??'internal','gateway_status'=>$p['gateway_status']??null,'redirect_url'=>$p['gateway_redirect_url']??null,'created_at'=>$p['created_at']]; }
    public static function payment($params)
    {
        $u=Auth::require(false); $p=Database::one('SELECT * FROM payments WHERE id=?',[(int)$params['id']]); if(!$p) Http::fail(404,'Transaksi tidak ditemukan.');
        if ($u['role']!=='admin' && (int)$p['team_id'] !== (int)(Database::one('SELECT id FROM teams WHERE user_id=?',[$u['id']])['id']??0)) Http::fail(403,'Tidak diizinkan.');
        return self::paymentView($p);
    }
    // Simulasi internal hanya untuk transaksi internal, bukan transaksi Midtrans.
    public static function simulate($params)
    {
        $cfg = require dirname(__DIR__, 2) . '/config.php';
        if (($cfg['payment_mode'] ?? 'production') !== 'sandbox') Http::fail(404, 'Simulasi pembayaran hanya tersedia pada mode sandbox.');
        $u=self::requireRole(['team']); $t=Auth::team(); $b=Http::body(); $pdo=Database::pdo();
        $p=Database::one('SELECT * FROM payments WHERE id=? AND team_id=?',[(int)$params['id'],$t['id']]); if(!$p) Http::fail(404,'Transaksi tidak ditemukan.');
        if(($p['gateway']??'internal')==='midtrans') Http::fail(404,'Transaksi ini diproses melalui Midtrans Sandbox.');
        if($p['status']!=='pending') return self::paymentView($p);
        if(!in_array($b['status']??'', ['success','failed'],true)) Http::fail(422,'Status pembayaran tidak valid.');
        $pdo->beginTransaction();
        try {
            if($b['status']==='failed') {
                Database::run("UPDATE payments SET status='failed' WHERE id=?",[$p['id']]);
                if($p['booking_type']!=='subscription') { $booking=Database::one('SELECT id FROM service_bookings WHERE code=?',[$p['booking_code']]); if($booking){Database::run("UPDATE service_bookings SET status='cancelled' WHERE id=?",[$booking['id']]);Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?',[$booking['id']]);} }
            } elseif($p['booking_type']==='subscription') {
                $plan=Database::one('SELECT * FROM subscription_plans WHERE id=?',[$p['plan_id']]); if(!$plan) throw new RuntimeException('Paket langganan tidak ditemukan.');
                $start=date('Y-m-d'); $end=date('Y-m-d',strtotime($start.' +'.(int)$plan['duration_days'].' days'));
                Database::run("UPDATE payments SET status='success' WHERE id=?",[$p['id']]);
                Database::run("INSERT INTO subscriptions (team_id,plan_id,start_date,end_date,status,payment_id) VALUES (?,?,?,?,'active',?)",[$t['id'],$plan['id'],$start,$end,$p['id']]);
                Notifier::toTeam($t['id'],"Premium aktif hingga {$end}. ELO kini diperbarui otomatis.",'/tim/premium');
            } else {
                Database::run("UPDATE payments SET status='held' WHERE id=?",[$p['id']]);
                $booking=Database::one('SELECT b.*,p.user_id FROM service_bookings b JOIN provider_profiles p ON p.id=b.provider_id WHERE b.code=?',[$p['booking_code']]);
                if($booking){Database::run("UPDATE service_bookings SET status='pending' WHERE id=?",[$booking['id']]);Notifier::toUser($booking['user_id'],"Pesanan baru {$booking['code']} dari {$t['team_name']}.",'/penyedia/pesanan');}
            }
            $pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        return self::paymentView(Database::one('SELECT * FROM payments WHERE id=?',[$p['id']]));
    }
    public static function paymentForTeam($params){return self::payment($params);}

    private static function startMidtrans($payment)
    {
        $user = Database::one('SELECT u.name,u.email,u.phone FROM users u JOIN teams t ON t.user_id=u.id WHERE t.id=?', [(int) $payment['team_id']]);
        if (!$user) Http::fail(404, 'Data akun untuk checkout tidak ditemukan.');
        $config = require dirname(__DIR__, 2) . '/config.php';
        $frontend = rtrim((string) ($config['frontend_url'] ?? 'http://127.0.0.1:5173'), '/');
        $finishUrl = $frontend . '/tim/payment/finish?payment_id=' . (int) $payment['id'];
        try {
            $expiryMinutes = (int) ($config['midtrans_expiry_minutes'] ?? (getenv('MIDTRANS_EXPIRY_MINUTES') ?: 0));
            $snap = MidtransGateway::createSnap($payment['gateway_order_id'], (int) $payment['amount'], $user, $payment['booking_code'], $finishUrl, $expiryMinutes);
            if (empty($snap['token']) || empty($snap['redirect_url']) || strpos($snap['redirect_url'], 'https://app.sandbox.midtrans.com/') !== 0) {
                throw new RuntimeException('Midtrans tidak mengembalikan URL checkout sandbox yang valid.');
            }
            Database::run('UPDATE payments SET gateway_token=?,gateway_redirect_url=?,gateway_status=NULL WHERE id=? AND status=\'pending\'', [$snap['token'], $snap['redirect_url'], $payment['id']]);
        } catch (Throwable $error) {
            self::failPendingPayment((int) $payment['id'], 'Gagal membuat sesi pembayaran Midtrans.');
            Http::fail(502, $error->getMessage());
        }
        $payment = Database::one('SELECT * FROM payments WHERE id=?', [$payment['id']]);
        return ['payment'=>self::paymentView($payment),'redirect_url'=>$payment['gateway_redirect_url']];
    }

    private static function failPendingPayment($paymentId, $reason)
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $payment = Database::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$paymentId]);
            if ($payment && $payment['status'] === 'pending') {
                Database::run("UPDATE payments SET status='failed',gateway_status=? WHERE id=?", [$reason, $paymentId]);
                if ($payment['booking_type'] !== 'subscription') {
                    $booking = Database::one('SELECT id FROM service_bookings WHERE code=?', [$payment['booking_code']]);
                    if ($booking) {
                        Database::run("UPDATE service_bookings SET status='cancelled' WHERE id=? AND status='awaiting_payment'", [$booking['id']]);
                        Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?', [$booking['id']]);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function applyMidtransStatus($payment, $remote)
    {
        if (empty($remote['order_id']) || !hash_equals((string) $payment['gateway_order_id'], (string) $remote['order_id'])) {
            Http::fail(422, 'Order ID pada respons Midtrans tidak cocok.');
        }
        if (!isset($remote['gross_amount']) || number_format((float) $remote['gross_amount'], 2, '.', '') !== number_format((float) $payment['amount'], 2, '.', '')) {
            Http::fail(422, 'Nominal transaksi Midtrans tidak cocok.');
        }
        $remoteStatus = strtolower((string) ($remote['transaction_status'] ?? 'pending'));
        $fraud = strtolower((string) ($remote['fraud_status'] ?? 'accept'));
        $success = $remoteStatus === 'settlement' || ($remoteStatus === 'capture' && $fraud === 'accept');
        // Snap card attempts can be retried under the same order ID after a deny.
        // Keep local payment/booking pending until Midtrans reports a terminal state
        // (cancel, expire, or failure), so a later successful retry is not orphaned.
        $failed = in_array($remoteStatus, ['cancel','expire','failure'], true);
        $refunded = in_array($remoteStatus, ['refund','partial_refund'], true);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $current = Database::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [(int) $payment['id']]);
            if (!$current) Http::fail(404, 'Transaksi tidak ditemukan.');
            if ($current['status'] !== 'pending') {
                Database::run('UPDATE payments SET gateway_status=?,gateway_transaction_id=COALESCE(?,gateway_transaction_id) WHERE id=?', [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
                $pdo->commit();
                return Database::one('SELECT * FROM payments WHERE id=?', [$current['id']]);
            }
            if ($success) {
                if ($current['booking_type'] === 'subscription') {
                    $plan = Database::one('SELECT * FROM subscription_plans WHERE id=?', [(int) $current['plan_id']]);
                    if (!$plan) throw new RuntimeException('Paket langganan tidak ditemukan.');
                    $start = date('Y-m-d');
                    $end = date('Y-m-d', strtotime($start . ' +' . (int) $plan['duration_days'] . ' days'));
                    Database::run("UPDATE payments SET status='success',gateway_status=?,gateway_transaction_id=?,paid_at=NOW() WHERE id=?", [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
                    Database::run("INSERT INTO subscriptions (team_id,plan_id,start_date,end_date,status,payment_id) VALUES (?,?,?,?,'active',?)", [$current['team_id'],$plan['id'],$start,$end,$current['id']]);
                    Notifier::toTeam($current['team_id'], "Pembayaran Midtrans berhasil. Premium aktif hingga {$end}.", '/tim/premium');
                } else {
                    $booking = Database::one('SELECT b.*,p.user_id FROM service_bookings b JOIN provider_profiles p ON p.id=b.provider_id WHERE b.code=? FOR UPDATE', [$current['booking_code']]);
                    if (!$booking || $booking['status'] !== 'awaiting_payment') throw new RuntimeException('Booking tidak lagi menunggu pembayaran.');
                    Database::run("UPDATE payments SET status='held',gateway_status=?,gateway_transaction_id=?,paid_at=NOW() WHERE id=?", [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
                    Database::run("UPDATE service_bookings SET status='pending' WHERE id=?", [$booking['id']]);
                    Notifier::toUser($booking['user_id'], "Pesanan baru {$booking['code']} telah dibayar dan menunggu konfirmasi Anda.", '/penyedia/pesanan');
                }
            } elseif ($failed) {
                Database::run("UPDATE payments SET status='failed',gateway_status=?,gateway_transaction_id=? WHERE id=?", [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
                if ($current['booking_type'] !== 'subscription') {
                    $booking = Database::one('SELECT id FROM service_bookings WHERE code=?', [$current['booking_code']]);
                    if ($booking) {
                        Database::run("UPDATE service_bookings SET status='cancelled' WHERE id=? AND status='awaiting_payment'", [$booking['id']]);
                        Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?', [$booking['id']]);
                    }
                }
                Notifier::toTeam($current['team_id'], 'Pembayaran Midtrans gagal atau kedaluwarsa. Transaksi belum diproses.', $current['booking_type'] === 'subscription' ? '/tim/premium' : '/tim/jasa?tab=pesanan');
            } elseif ($refunded) {
                Database::run("UPDATE payments SET status='refunded',gateway_status=?,gateway_transaction_id=? WHERE id=?", [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
                if ($current['booking_type'] === 'subscription') Database::run("UPDATE subscriptions SET status='cancelled' WHERE payment_id=?", [$current['id']]);
            } else {
                Database::run('UPDATE payments SET gateway_status=?,gateway_transaction_id=COALESCE(?,gateway_transaction_id) WHERE id=?', [$remoteStatus, $remote['transaction_id'] ?? null, $current['id']]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return Database::one('SELECT * FROM payments WHERE id=?', [$payment['id']]);
    }

    /**
     * UC-07/09/10 exception "gateway tidak merespons": cek ulang transaksi Midtrans yang masih pending
     * secara berkala (dipanggil cron), agar status tetap benar walau webhook gagal dan pengguna menutup
     * halaman. Transaksi yang tidak pernah dibuka di Snap selama 24 jam dianggap gagal dan slot dilepas.
     */
    public static function reconcilePendingPayments($limit = 100, $dryRun = false)
    {
        $rows = Database::all("SELECT * FROM payments WHERE status='pending' AND gateway='midtrans' AND gateway_order_id IS NOT NULL
            AND created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE) ORDER BY id LIMIT " . (int) $limit);
        $counts = ['checked' => count($rows), 'updated' => 0, 'abandoned' => 0];
        if ($dryRun) return $counts;
        foreach ($rows as $payment) {
            try {
                $remote = MidtransGateway::status($payment['gateway_order_id']);
                if ((int) ($remote['_http_status'] ?? 0) === 404) {
                    if (strtotime($payment['created_at']) < strtotime('-24 hours')) {
                        self::failPendingPayment($payment['id'], 'not_started_expired');
                        $counts['abandoned']++;
                    }
                    continue;
                }
                // applyMidtransStatus menghentikan request lewat Http::fail bila data tidak cocok; di CLI itu
                // akan menghentikan seluruh cron, jadi validasi dulu di sini.
                $orderOk = !empty($remote['order_id']) && hash_equals((string) $payment['gateway_order_id'], (string) $remote['order_id']);
                $amountOk = isset($remote['gross_amount']) && number_format((float) $remote['gross_amount'], 2, '.', '') === number_format((float) $payment['amount'], 2, '.', '');
                if (!$orderOk || !$amountOk) { fwrite(STDERR, "Pembayaran {$payment['code']}: data Midtrans tidak cocok, dilewati.\n"); continue; }
                $after = self::applyMidtransStatus($payment, $remote);
                if ($after && $after['status'] !== 'pending') $counts['updated']++;
            } catch (Throwable $error) {
                fwrite(STDERR, "Pembayaran {$payment['code']} belum dapat dicek: {$error->getMessage()}
");
            }
        }
        return $counts;
    }

    public static function refreshMidtransPayment($params)
    {
        $u = Auth::require(false);
        $payment = Database::one('SELECT * FROM payments WHERE id=?', [(int) $params['id']]);
        if (!$payment) Http::fail(404, 'Transaksi tidak ditemukan.');
        $team = Database::one('SELECT id FROM teams WHERE user_id=?', [(int) $u['id']]);
        if ($u['role'] !== 'admin' && (int) $payment['team_id'] !== (int) ($team['id'] ?? 0)) Http::fail(403, 'Tidak diizinkan.');
        if (($payment['gateway'] ?? '') !== 'midtrans' || $payment['status'] !== 'pending') return self::paymentView($payment);
        try {
            $remote = MidtransGateway::status($payment['gateway_order_id']);
            if (($remote['_http_status'] ?? 0) === 404) {
                Database::run("UPDATE payments SET gateway_status='not_started' WHERE id=? AND status='pending'", [$payment['id']]);
                $payment['gateway_status'] = 'not_started';
            } else {
                $payment = self::applyMidtransStatus($payment, $remote);
            }
        } catch (Throwable $error) {
            Http::fail(502, 'Status pembayaran belum dapat diperiksa ke Midtrans. Coba lagi beberapa saat.');
        }
        return self::paymentView($payment);
    }

    /** Recreate an unused Snap session after the customer returns from an expired/abandoned page. */
    public static function reopenMidtransPayment($params)
    {
        $u = Auth::require(false);
        $payment = Database::one('SELECT * FROM payments WHERE id=?', [(int) $params['id']]);
        if (!$payment) Http::fail(404, 'Transaksi tidak ditemukan.');
        $team = Database::one('SELECT id FROM teams WHERE user_id=?', [(int) $u['id']]);
        if ($u['role'] !== 'admin' && (int) $payment['team_id'] !== (int) ($team['id'] ?? 0)) Http::fail(403, 'Tidak diizinkan.');
        if (($payment['gateway'] ?? '') !== 'midtrans' || $payment['status'] !== 'pending') Http::fail(409, 'Transaksi ini tidak dapat dibuka ulang.');

        try { $remote = MidtransGateway::status($payment['gateway_order_id']); }
        catch (Throwable $error) { Http::fail(502, 'Sesi pembayaran belum dapat diperiksa ke Midtrans. Coba lagi beberapa saat.'); }
        if (($remote['_http_status'] ?? 0) !== 404) {
            $payment = self::applyMidtransStatus($payment, $remote);
            if ($payment['status'] !== 'pending') Http::fail(409, 'Status transaksi sudah berubah. Periksa status pembayaran terlebih dahulu.');
            Http::fail(409, 'Transaksi pembayaran sudah dibuat di Midtrans. Lanjutkan pembayaran pada sesi yang sedang berlangsung.');
        }

        return self::startMidtrans($payment);
    }

    public static function midtransNotification()
    {
        $body = Http::body();
        $orderId = trim((string) ($body['order_id'] ?? ''));
        if ($orderId === '') Http::fail(422, 'Order ID notifikasi wajib diisi.');
        // Verifikasi signature_key Midtrans sebelum memanggil API status (menolak notifikasi palsu lebih awal).
        if (!MidtransGateway::validSignature($body)) Http::fail(403, 'Signature notifikasi Midtrans tidak valid.');
        $payment = Database::one("SELECT * FROM payments WHERE gateway='midtrans' AND gateway_order_id=?", [$orderId]);
        if (!$payment) Http::fail(404, 'Transaksi Midtrans tidak dikenal.');
        try {
            $remote = MidtransGateway::status($orderId);
            if (($remote['_http_status'] ?? 0) === 404) Http::fail(404, 'Transaksi belum tercatat di Midtrans.');
            self::applyMidtransStatus($payment, $remote);
        } catch (Throwable $error) {
            Http::fail(502, 'Notifikasi Midtrans belum dapat diverifikasi.');
        }
        return ['ok' => true];
    }

    public static function commission(){Auth::require(false);$rows=Database::all('SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN (?,?)',['provider_commission','team_fee']);$out=['provider_commission'=>10,'team_fee'=>5];foreach($rows as $r)$out[$r['setting_key']]=(float)$r['setting_value'];return $out;}

    public static function eloMine()
    {
        self::requireRole(['team']);$t=Auth::team();if(!self::premium($t['id']))Http::fail(403,'Fitur ELO memerlukan langganan Premium.');$sid=P::sportId($_GET['sport']??null)?:$t['primary_sport_id'];
        $rating=P::elo($t['id'],$sid);[$w,$d,$l]=P::record($t['id'],$sid);$row=Database::one('SELECT COUNT(*) c FROM teams t JOIN users u ON u.id=t.user_id JOIN team_sports ts ON ts.team_id=t.id WHERE t.city=? AND ts.sport_category_id=? AND t.verified=1 AND u.status=\'verified\' AND (SELECT rating FROM elo_ratings er WHERE er.team_id=t.id AND er.sport_category_id=? LIMIT 1)>=?',[$t['city'],$sid,$sid,$rating]);
        $rank=(int)$row['c'];$hist=Database::all('SELECT DATE(created_at) date,rating,delta FROM elo_history WHERE team_id=? AND sport_category_id=? ORDER BY created_at,id',[$t['id'],$sid]);
        $sub=self::premium($t['id']);return ['sport'=>P::sportName($sid),'team_name'=>$t['team_name'],'city'=>$t['city'],'rating'=>$rating,'last_delta'=>(int)($hist[count($hist)-1]['delta']??0),'rank'=>$rank,'total_teams'=>(int)(Database::one('SELECT COUNT(*) c FROM teams t JOIN users u ON u.id=t.user_id JOIN team_sports ts ON ts.team_id=t.id WHERE t.city=? AND ts.sport_category_id=? AND t.verified=1 AND u.status=\'verified\'',[$t['city'],$sid])['c']??0),'wins'=>$w,'draws'=>$d,'losses'=>$l,'played'=>$w+$d+$l,'win_rate'=>$w+$d+$l?round($w*100/($w+$d+$l)):0,'history'=>$hist,'is_premium'=>true,'subscription'=>['start_date'=>$sub['start_date'],'end_date'=>$sub['end_date'],'status'=>$sub['status']],'last_update'=>$hist?end($hist)['date']:null];
    }
    public static function leaderboard()
    {
        // UC-08: leaderboard ELO hanya untuk tim Premium aktif.
        self::requireRole(['team']);$mine=Auth::team();if(!self::premium($mine['id']))Http::fail(403,'Fitur ELO memerlukan langganan Premium.');$sid=P::sportId($_GET['sport']??null)?:$mine['primary_sport_id'];$city=trim((string)($_GET['city']??$mine['city']));
        $rows=Database::all("SELECT t.id,t.team_name,COALESCE(e.rating,1000) elo,u.id=user_id FROM teams t JOIN users u ON u.id=t.user_id JOIN team_sports ts ON ts.team_id=t.id LEFT JOIN elo_ratings e ON e.team_id=t.id AND e.sport_category_id=ts.sport_category_id WHERE t.verified=1 AND u.status='verified' AND t.city=? AND ts.sport_category_id=? ORDER BY elo DESC,t.team_name",[$city,$sid]);
        $out=[];foreach($rows as $i=>$r){[$w,$d,$l]=P::record($r['id'],$sid);$out[]=['id'=>(int)$r['id'],'team_name'=>$r['team_name'],'played'=>$w+$d+$l,'elo'=>(int)$r['elo'],'is_me'=>(int)$r['id']===(int)$mine['id'],'rank'=>$i+1];}return $out;
    }

    public static function applyElo($matchId)
    {
        $m=Database::one("SELECT m.*,r.score_a,r.score_b FROM matches m JOIN match_results r ON r.match_id=m.id WHERE m.id=? AND m.status='final' AND r.status='final'",[$matchId]);if(!$m)return;
        $a=(int)$m['team_a_id'];$b=(int)$m['team_b_id'];$sid=(int)$m['sport_category_id'];
        foreach([$a,$b] as $tid){if(Database::one('SELECT id FROM elo_history WHERE team_id=? AND match_id=?',[$tid,$matchId]))return;}
        $premiumA=self::premium($a);$premiumB=self::premium($b);if(!$premiumA&&!$premiumB)return;
        $ra=P::elo($a,$sid);$rb=P::elo($b,$sid);$sa=(int)$m['score_a'];$sb=(int)$m['score_b'];$actualA=$sa>$sb?1:($sa===$sb?0.5:0);$expectedA=1/(1+pow(10,($rb-$ra)/400));$deltaA=(int)round(32*($actualA-$expectedA));$deltaB=-$deltaA;
        $pdo=Database::pdo();$owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
        try{foreach([[$a,$premiumA,$deltaA],[$b,$premiumB,$deltaB]] as [$tid,$active,$delta]){if(!$active)continue;$new=P::elo($tid,$sid)+$delta;Database::run('UPDATE elo_ratings SET rating=?,updated_at=CURDATE() WHERE team_id=? AND sport_category_id=?',[$new,$tid,$sid]);Database::run('INSERT INTO elo_history (team_id,sport_category_id,match_id,rating,delta) VALUES (?,?,?,?,?)',[$tid,$sid,$matchId,$new,$delta]);}if($owns)$pdo->commit();}catch(Throwable $e){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public static function providers()
    {
        self::requireRole(['team']);$where=["u.status='verified'","p.verification_status='verified'","p.moderation_hidden=0"];$params=[];$type=$_GET['type']??'all';if(in_array($type,['referee','photographer'],true)){$where[]='p.service_type=?';$params[]=$type;}if(!empty($_GET['city'])){$where[]='p.city=?';$params[]=$_GET['city'];}
        $sid=P::sportId($_GET['sport']??null);if($sid){$where[]="(p.service_type='photographer' OR JSON_CONTAINS(p.specialization,JSON_QUOTE(?)))";$params[]=P::sportName($sid);}
        $rows=Database::all('SELECT p.* FROM provider_profiles p JOIN users u ON u.id=p.user_id WHERE '.implode(' AND ',$where),$params);$views=array_map([self::class,'providerView'],$rows);$date=$_GET['date']??'';if($date!=='')foreach($views as &$v)$v['available_on_date']=(bool)array_filter($v['slots'],fn($s)=>$s['date']===$date);unset($v);usort($views,fn($a,$b)=>($b['available_on_date']??false)<=>($a['available_on_date']??false) ?: $b['rating']<=>$a['rating']);return $views;
    }
    public static function provider($params){self::requireRole(['team']);$p=Database::one("SELECT p.* FROM provider_profiles p JOIN users u ON u.id=p.user_id WHERE p.id=? AND p.verification_status='verified' AND p.moderation_hidden=0 AND u.status='verified'",[(int)$params['id']]);if(!$p)Http::fail(404,'Penyedia tidak tersedia.');return self::providerView($p);}

    public static function createBooking()
    {
        self::requireRole(['team']);$t=Auth::team();$b=Http::body();$p=Database::one("SELECT p.*,u.name FROM provider_profiles p JOIN users u ON u.id=p.user_id WHERE p.id=? AND p.verification_status='verified' AND p.moderation_hidden=0 AND u.status='verified'",[(int)($b['provider_id']??0)]);if(!$p)Http::fail(404,'Penyedia tidak tersedia.');
        $date=(string)($b['date']??'');$time=substr((string)($b['time']??''),0,5);$loc=trim((string)($b['location']??''));if(!$date||!preg_match('/^\d{2}:\d{2}$/',$time))Http::fail(422,'Pilih tanggal dan waktu.');if($loc==='')Http::fail(422,'Lokasi wajib diisi.',['location'=>'Lokasi wajib diisi.']);
        // UC-09/UC-10 prasyarat: pesanan jasa selalu terkait pertandingan yang sudah terjadwal.
        if(empty($b['match_id']))Http::fail(422,'Pilih pertandingan terjadwal. Jasa wasit/fotografer dipesan untuk pertandingan yang sudah dijadwalkan.',['match_id'=>'Pilih pertandingan.']);
        $pdo=Database::pdo();$pdo->beginTransaction();try{$match=Database::one("SELECT m.*,a.team_name a_name,b.team_name b_name FROM matches m JOIN teams a ON a.id=m.team_a_id JOIN teams b ON b.id=m.team_b_id WHERE m.id=? AND (m.team_a_id=? OR m.team_b_id=?) AND m.status='scheduled'",[(int)$b['match_id'],$t['id'],$t['id']]);if(!$match)Http::fail(422,'Pertandingan terjadwal tidak ditemukan.');
            if($date!==$match['match_date'])Http::fail(422,'Pilih slot pada tanggal pertandingan.',['date'=>'Tanggal slot harus sama dengan tanggal pertandingan.']);
            $slot=Database::one('SELECT * FROM provider_slots WHERE provider_id=? AND available_date=? AND available_time=? AND booking_id IS NULL FOR UPDATE',[$p['id'],$date,$time]);if(!$slot)Http::fail(409,'Tidak tersedia pada jadwal tersebut. Pilih slot lain.');
            // FR-27: wasit wajib memiliki spesialisasi cabang pertandingan.
            $sport=(int)$match['sport_category_id'];if($p['service_type']==='referee'){$special=json_decode($p['specialization'],true)?:[];if(!in_array(P::sportName($sport),$special,true))Http::fail(422,'Wasit tidak memiliki spesialisasi cabang olahraga pertandingan.');}
            $code='JS-'.strtoupper(bin2hex(random_bytes(4)));$label=$match['a_name'].' vs '.$match['b_name'];$duration=(int)$slot['duration'];
            Database::run("INSERT INTO service_bookings (code,provider_id,team_id,match_id,match_label,sport_category_id,booking_date,booking_time,duration,location,price,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'awaiting_payment')",[$code,$p['id'],$t['id'],$match['id']??null,$label,$sport,$date,$time,$duration,$loc,(int)$p['rate']]);$bid=Database::lastId();
            $settings=Database::all('SELECT setting_key,setting_value FROM app_settings WHERE setting_key=?',['team_fee']);$fee=(float)($settings[0]['setting_value']??5);$amount=(int)$p['rate']+(int)round((int)$p['rate']*$fee/100);$tx='TX-'.strtoupper(bin2hex(random_bytes(5)));
            Database::run('INSERT INTO payments (code,booking_type,booking_code,team_id,provider_id,user_label,amount,method,status,gateway,gateway_order_id) VALUES (?,?,?,?,?,?,?, ?,\'pending\',\'midtrans\',?)',[$tx,$p['service_type'],$code,$t['id'],$p['id'],$t['team_name'],$amount,'Midtrans Snap',$tx]);$pid=Database::lastId();Database::run('UPDATE service_bookings SET payment_id=? WHERE id=?',[$pid,$bid]);Database::run('UPDATE provider_slots SET booking_id=? WHERE id=?',[$bid,$slot['id']]);$pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        $payment=Database::one('SELECT * FROM payments WHERE id=?',[$pid]);$checkout=self::startMidtrans($payment);$row=Database::one('SELECT b.*,s.name sport_name FROM service_bookings b LEFT JOIN sport_categories s ON s.id=b.sport_category_id WHERE b.id=?',[$bid]);return ['booking'=>self::bookingView($row),'payment'=>$checkout['payment'],'redirect_url'=>$checkout['redirect_url']];
    }
    public static function myBookings(){self::requireRole(['team']);$t=Auth::team();$rows=Database::all("SELECT b.*,s.name sport_name FROM service_bookings b LEFT JOIN sport_categories s ON s.id=b.sport_category_id WHERE b.team_id=? AND b.status<>'awaiting_payment' ORDER BY b.booking_date DESC,b.id DESC",[$t['id']]);return array_map([self::class,'bookingView'],$rows);}
    public static function reviews()
    {
        if(!empty($_GET['provider_id'])){$rows=Database::all('SELECT r.*,u.name provider_name,t.team_name FROM service_reviews r JOIN provider_profiles p ON p.id=r.provider_id JOIN users u ON u.id=p.user_id JOIN teams t ON t.id=r.team_id WHERE r.provider_id=? AND r.moderation_hidden=0 ORDER BY r.created_at DESC LIMIT 20',[(int)$_GET['provider_id']]);return array_map(fn($r)=>['id'=>(int)$r['id'],'team_id'=>(int)$r['team_id'],'provider_id'=>(int)$r['provider_id'],'booking_code'=>'','rating'=>(int)$r['rating'],'comment'=>$r['comment'],'author'=>$r['team_name'],'provider_name'=>$r['provider_name'],'created_at'=>$r['created_at']],$rows);}
        self::requireRole(['team']);$t=Auth::team();$b=Http::body();$booking=Database::one("SELECT * FROM service_bookings WHERE code=? AND team_id=? AND status IN ('done','paid_out')",[trim((string)($b['booking_code']??'')),$t['id']]);if(!$booking)Http::fail(422,'Layanan belum selesai. Ulasan tersedia setelah layanan selesai.');$rating=filter_var($b['rating']??null,FILTER_VALIDATE_INT);if($rating===false||$rating<1||$rating>5)Http::fail(422,'Beri rating bintang sebelum mengirim.',['rating'=>'Rating wajib diisi.']);$comment=trim((string)($b['comment']??''));Database::run('INSERT INTO service_reviews (booking_id,provider_id,team_id,rating,comment) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment)',[$booking['id'],$booking['provider_id'],$t['id'],$rating,$comment]);$p=Database::one('SELECT user_id FROM provider_profiles WHERE id=?',[$booking['provider_id']]);Notifier::toUser($p['user_id'],"{$t['team_name']} memberi ulasan {$rating}/5.",'/penyedia');return ['message'=>'Terima kasih! Ulasan tampil di profil penyedia.'];
    }

    private static function providerForUser(){self::requireRole(['referee','photographer']);$p=Database::one('SELECT * FROM provider_profiles WHERE user_id=?',[Auth::$user['id']]);if(!$p)Http::fail(404,'Profil penyedia belum tersedia.');return $p;}
    public static function providerSummary(){ $p=self::providerForUser();$period=date('Y-m');$rows=Database::all("SELECT price,status FROM service_bookings WHERE provider_id=? AND DATE_FORMAT(booking_date,'%Y-%m')=?",[$p['id'],$period]);$done=array_filter($rows,fn($r)=>in_array($r['status'],['done','paid_out'],true));$commission=(float)(Database::one("SELECT setting_value FROM app_settings WHERE setting_key='provider_commission'")['setting_value']??10);$rating=Database::one('SELECT AVG(rating) rating,COUNT(*) c FROM service_reviews WHERE provider_id=? AND moderation_hidden=0',[$p['id']]);return ['verified'=>$p['verification_status']==='verified','type'=>$p['service_type'],'name'=>Auth::$user['name'],'net_month'=>array_sum(array_map(fn($r)=>(int)$r['price']-(int)round((int)$r['price']*$commission/100),$done)),'done_month'=>count($done),'new_orders'=>(int)(Database::one("SELECT COUNT(*) c FROM service_bookings WHERE provider_id=? AND status='pending'",[$p['id']])['c']??0),'rating'=>round((float)($rating['rating']??0),1),'review_count'=>(int)($rating['c']??0),'commission'=>$commission];}
    public static function providerBookings(){ $p=self::providerForUser();$params=[$p['id']];$sql='SELECT b.*,s.name sport_name FROM service_bookings b LEFT JOIN sport_categories s ON s.id=b.sport_category_id WHERE b.provider_id=? AND b.status<>\'awaiting_payment\'';if(!empty($_GET['status'])&&is_string($_GET['status'])){$statuses=array_values(array_filter(explode(',',$_GET['status'])));$statuses=array_intersect($statuses,['pending','accepted','rejected','done','paid_out','cancelled']);if($statuses){$sql.=' AND b.status IN ('.implode(',',array_fill(0,count($statuses),'?')).')';array_push($params,...$statuses);}}$sql.=' ORDER BY b.booking_date,b.id';return array_map([self::class,'bookingView'],Database::all($sql,$params));}

    /** Cancel a pending charge or refund a settled booking before it is cancelled locally. */
    public static function reverseBookingPayment($payment, $reason)
    {
        if (!$payment) return ['status' => 'refunded', 'gateway_status' => 'refund'];
        $status = 'refunded';
        $gatewayStatus = 'refund';
        if (($payment['gateway'] ?? '') === 'midtrans') {
            $orderId = trim((string) ($payment['gateway_order_id'] ?? ''));
            if ($orderId === '') throw new RuntimeException('ID transaksi Midtrans tidak tersedia.');
            $remote = MidtransGateway::status($orderId);
            if ((int) ($remote['_http_status'] ?? 0) === 404) {
                $status = 'failed';
                $gatewayStatus = 'not_found';
                Database::run('UPDATE payments SET status=?,gateway_status=? WHERE id=?', [$status, $gatewayStatus, $payment['id']]);
                return ['status' => $status, 'gateway_status' => $gatewayStatus];
            }
            $remoteStatus = strtolower((string) ($remote['transaction_status'] ?? ''));
            if ($remoteStatus === 'settlement') {
                MidtransGateway::refund($orderId, (int) $payment['amount'], 'RF-' . $orderId, (string) $reason);
                $status = 'refunded';
                $gatewayStatus = 'refund';
            } elseif (in_array($remoteStatus, ['capture', 'authorize', 'pending'], true)) {
                MidtransGateway::cancel($orderId);
                $confirmed = MidtransGateway::status($orderId);
                $confirmedStatus = strtolower((string) ($confirmed['transaction_status'] ?? ''));
                if (in_array($confirmedStatus, ['refund'], true)) {
                    $status = 'refunded';
                    $gatewayStatus = $confirmedStatus;
                } elseif (in_array($confirmedStatus, ['cancel', 'expire', 'deny', 'failure'], true)) {
                    $status = 'failed';
                    $gatewayStatus = $confirmedStatus;
                } else {
                    throw new RuntimeException('Midtrans belum mengonfirmasi pembatalan transaksi.');
                }
            } elseif ($remoteStatus === 'refund') {
                $status = 'refunded';
                $gatewayStatus = $remoteStatus;
            } elseif (in_array($remoteStatus, ['cancel', 'expire', 'deny', 'failure'], true)) {
                $status = 'failed';
                $gatewayStatus = $remoteStatus;
            } else {
                throw new RuntimeException('Status pembayaran Midtrans belum memungkinkan pembatalan atau refund.');
            }
        }
        Database::run('UPDATE payments SET status=?,gateway_status=? WHERE id=?', [$status, $gatewayStatus, $payment['id']]);
        return ['status' => $status, 'gateway_status' => $gatewayStatus];
    }

    /**
     * UC-05 + UC-09/10: pertandingan dibatalkan atau jadwalnya berubah, jadi pesanan wasit/fotografer
     * yang masih berjalan dibatalkan, slot dilepas, dan dana dikembalikan lewat Midtrans.
     * Melempar exception bila gateway belum mengonfirmasi agar pemanggil tidak mengubah pertandingan.
     */
    public static function cancelMatchBookings($matchId, $reason)
    {
        $ids = array_column(Database::all("SELECT id FROM service_bookings WHERE match_id=? AND status IN ('awaiting_payment','pending','accepted')", [(int) $matchId]), 'id');
        $count = 0;
        foreach ($ids as $id) {
            $db = Database::pdo();
            $db->beginTransaction();
            try {
                $hint = Database::one('SELECT payment_id FROM service_bookings WHERE id=?', [(int) $id]);
                $payment = $hint && $hint['payment_id'] ? Database::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$hint['payment_id']]) : null;
                $b = Database::one('SELECT * FROM service_bookings WHERE id=? FOR UPDATE', [(int) $id]);
                if (!$b || !in_array($b['status'], ['awaiting_payment', 'pending', 'accepted'], true)) { $db->commit(); continue; }
                $reversal = self::reverseBookingPayment($payment, $reason);
                Database::run("UPDATE service_bookings SET status='cancelled' WHERE id=?", [$b['id']]);
                Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?', [$b['id']]);
                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
            $count++;
            if ($b['status'] !== 'awaiting_payment') {
                Notifier::toTeam($b['team_id'], "Pesanan {$b['code']} dibatalkan: {$reason}. Status dana: {$reversal['status']}.", '/tim/jasa?tab=pesanan');
                $provider = Database::one('SELECT user_id FROM provider_profiles WHERE id=?', [$b['provider_id']]);
                if ($provider) Notifier::toUser($provider['user_id'], "Pesanan {$b['code']} dibatalkan: {$reason}.", '/penyedia/pesanan');
            }
        }
        return $count;
    }

    public static function respondBooking($params)
    {
        $provider = self::providerForUser();
        if ($provider['verification_status'] !== 'verified') Http::fail(403, 'Akun Anda belum diverifikasi admin.');
        $db = Database::pdo();
        $db->beginTransaction();
        $bookingHint = Database::one('SELECT payment_id FROM service_bookings WHERE id=? AND provider_id=?', [(int) $params['id'], $provider['id']]);
        if (!$bookingHint) Http::fail(404, 'Pesanan tidak ditemukan.');
        // Keep the same payment -> booking lock order as the Midtrans webhook to avoid deadlocks.
        $payment = $bookingHint['payment_id'] ? Database::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$bookingHint['payment_id']]) : null;
        $booking = Database::one('SELECT * FROM service_bookings WHERE id=? AND provider_id=? FOR UPDATE', [(int) $params['id'], $provider['id']]);
        if (!$booking) Http::fail(404, 'Pesanan tidak ditemukan.');
        $body = Http::body();
        $action = $body['action'] ?? '';
        if (in_array($action, ['accept', 'reject'], true) && $booking['status'] !== 'pending') Http::fail(409, 'Pesanan sudah ditanggapi.');

        if ($action === 'accept') {
            $clash = Database::one(
                "SELECT code FROM service_bookings
                 WHERE provider_id=? AND id<>? AND booking_date=? AND status='accepted'
                   AND TIME(booking_time) < ADDTIME(TIME(?), SEC_TO_TIME(? * 60))
                   AND ADDTIME(TIME(booking_time), SEC_TO_TIME(duration * 60)) > TIME(?)
                 ORDER BY booking_time LIMIT 1",
                [$provider['id'], $booking['id'], $booking['booking_date'], $booking['booking_time'], $booking['duration'], $booking['booking_time']]
            );
            if ($clash && empty($body['force'])) Http::fail(409, "Jadwal bentrok dengan {$clash['code']}.", ['code' => 'CLASH']);
            Database::run("UPDATE service_bookings SET status='accepted' WHERE id=?", [$booking['id']]);
            Notifier::toTeam($booking['team_id'], Auth::$user['name'] . " menerima pesanan {$booking['code']}.", '/tim/jasa?tab=pesanan');
            $message = 'Pesanan diterima. Tim telah diberi tahu.';
        } elseif ($action === 'reject') {
            // Reverse/cancel the real gateway transaction before reporting success to the team.
            try { $reversal = self::reverseBookingPayment($payment, 'Booking ditolak penyedia'); }
            catch (Throwable $error) { Http::fail(502, 'Midtrans belum mengonfirmasi pembatalan/refund. Pesanan belum ditolak: ' . $error->getMessage()); }
            Database::run("UPDATE service_bookings SET status='rejected' WHERE id=?", [$booking['id']]);
            Database::run('UPDATE provider_slots SET booking_id=NULL WHERE booking_id=?', [$booking['id']]);
            Notifier::toTeam($booking['team_id'], Auth::$user['name'] . " menolak pesanan {$booking['code']}. Status dana: {$reversal['status']}.", '/tim/jasa?tab=pesanan');
            $message = 'Pesanan ditolak. Pembatalan atau refund dikirim ke Midtrans.';
        } elseif ($action === 'complete') {
            if ($booking['status'] !== 'accepted') Http::fail(409, 'Hanya pesanan yang diterima yang bisa diselesaikan.');
            // UC-11: "layanan selesai" hanya masuk akal setelah jadwal layanan tiba.
            $tz = new DateTimeZone('Asia/Jakarta');
            $startsAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $booking['booking_date'] . ' ' . substr(str_replace('.', ':', (string) $booking['booking_time']), 0, 5), $tz);
            if ($startsAt && $startsAt > new DateTimeImmutable('now', $tz)) Http::fail(409, 'Pesanan bisa ditandai selesai setelah jadwal layanan dimulai.');
            Database::run("UPDATE service_bookings SET status='done' WHERE id=?", [$booking['id']]);
            if ($payment) Database::run("UPDATE payments SET status='done' WHERE id=?", [$payment['id']]);
            Notifier::toTeam($booking['team_id'], "Layanan {$booking['code']} selesai. Beri ulasan.", '/tim/jasa?tab=pesanan');
            $message = 'Pesanan ditandai selesai.';
        } else {
            Http::fail(422, 'Aksi tidak dikenal.');
        }
        $db->commit();
        return ['message' => $message];
    }
    public static function slots(){ $p=self::providerForUser();$rows=Database::all('SELECT s.id,s.available_date date,s.available_time time,s.duration,b.code booking_code FROM provider_slots s LEFT JOIN service_bookings b ON b.id=s.booking_id WHERE s.provider_id=? ORDER BY s.available_date,s.available_time',[$p['id']]);$out=[];foreach($rows as $r){$r['id']=(int)$r['id'];$r['duration']=(int)$r['duration'];$out[$r['date']][]=$r;}return array_map(fn($date,$list)=>['date'=>$date,'slots'=>$list],array_keys($out),array_values($out));}
    public static function addSlot(){ $p=self::providerForUser();$b=Http::body();$date=(string)($b['date']??'');$time=substr((string)($b['time']??''),0,5);$duration=filter_var($b['duration']??60,FILTER_VALIDATE_INT);if(!$date||!preg_match('/^\d{2}:\d{2}$/',$time)||$duration===false||$duration<15||$duration>480)Http::fail(422,'Tanggal, jam, atau durasi tidak valid.');if($date<date('Y-m-d'))Http::fail(422,'Tanggal ketersediaan harus hari ini atau setelahnya.');try{Database::run('INSERT INTO provider_slots (provider_id,available_date,available_time,duration) VALUES (?,?,?,?)',[$p['id'],$date,$time,$duration]);}catch(PDOException $e){if($e->getCode()==='23000')Http::fail(409,'Slot tersebut sudah ada.');throw $e;}return ['message'=>'Slot ketersediaan ditambahkan.'];}
    public static function removeSlot($params){$p=self::providerForUser();$s=Database::one('SELECT * FROM provider_slots WHERE id=? AND provider_id=?',[(int)$params['id'],$p['id']]);if(!$s)Http::fail(404,'Slot tidak ditemukan.');if($s['booking_id'])Http::fail(409,'Slot sudah ditahan pesanan dan tidak bisa dihapus.');Database::run('DELETE FROM provider_slots WHERE id=?',[$s['id']]);return ['message'=>'Slot dihapus.'];}
    public static function earnings(){ $p=self::providerForUser();$period=(string)($_GET['period']??date('Y-m'));$params=[$p['id']];$sql="SELECT b.*,s.name sport_name FROM service_bookings b LEFT JOIN sport_categories s ON s.id=b.sport_category_id WHERE b.provider_id=? AND b.status IN ('done','paid_out','accepted')";if($period!=='all'){$sql.=" AND DATE_FORMAT(b.booking_date,'%Y-%m')=?";$params[]=$period;}$rows=array_map([self::class,'bookingView'],Database::all($sql.' ORDER BY b.booking_date DESC',$params));return ['period'=>$period,'rows'=>$rows,'total_net'=>array_sum(array_map(fn($r)=>$r['status']==='accepted'?0:$r['net'],$rows)),'payout_account'=>null];}
}
