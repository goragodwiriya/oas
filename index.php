<?php
 /**
 * index.php
 */
    if (!file_exists('settings/config.php')) {
    // install
    header('Location: install/index.php');
    exit;
    }

    /*
     * security headers ของหน้า HTML (API ตั้งของตัวเองใน Kotchasan\Http\Response)
     * .htaccess ของโปรเจ็คที่ใช้ "Header setifempty" จะไม่ทับค่าเหล่านี้
     *
     * CSP: script มาจากไฟล์ของเว็บนี้และ social login เท่านั้น ไม่มี 'unsafe-inline'
     * และ 'unsafe-eval' — Now.js ไม่สร้าง inline handler และหน้านี้กับโมดูล
     * (modules/<name>/admin.js) ไม่มี inline script (ตรวจ 21 หน้า ไม่มี violation 2026-11-11)
     * โมดูลที่ต้องโหลดสคริปต์จาก CDN ให้เพิ่ม host ใน script-src
     * ResponseHandler allowEval: true ต้องเพิ่ม 'unsafe-eval'
     * style ยังต้อง 'unsafe-inline' (attribute style ใน template และ editor)
     * blob: ของรูป/สื่อ = พรีวิวไฟล์ที่เลือกและ export กราฟ · frame-src มีวิดีโอฝัง (YouTube/Vimeo)
     */
    header('X-Frame-Options: SAMEORIGIN');
    header('Content-Security-Policy: '.implode('; ', [
        "default-src 'self'",
        "script-src 'self' https://accounts.google.com https://apis.google.com https://connect.facebook.net https://telegram.org https://*.telegram.org",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://accounts.google.com",
        "font-src 'self' data: https://fonts.gstatic.com",
        "img-src 'self' data: blob: https:",
        "media-src 'self' blob:",
        "connect-src 'self' https://accounts.google.com https://www.googleapis.com https://graph.facebook.com https://www.facebook.com",
        "frame-src 'self' https://accounts.google.com https://www.google.com https://maps.google.com https://www.facebook.com https://web.facebook.com https://access.line.me https://oauth.line.me https://oauth.telegram.org https://t.me https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com",
        "worker-src 'self' blob:",
        "frame-ancestors 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'"
    ]));
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $cfg = include 'settings/config.php';

    // ค่าเหล่านี้มาจาก config ของ tenant ที่ init() merge ให้แล้ว (ไม่ใช่ค่ากลาง)
    //
    // ?v= ของทุกไฟล์ที่หน้านี้โหลด = reversion (เปลี่ยนเมื่อบันทึกการตั้งค่า) . เวลาแก้ไขล่าสุดของไฟล์
    // เหล่านั้น — .js/.css ถูกเก็บทั้งใน cache ของเบราว์เซอร์ (.htaccess 1 สัปดาห์) และของ service worker
    // (ไฟล์ที่ติด ?v= ไม่ถามเซิร์ฟเวอร์อีกจนกว่า ?v= จะเปลี่ยน) เลขที่ไม่เปลี่ยนตามไฟล์ทำให้ sync Now/
    // หรือแก้ admin.js ของโมดูลแล้วผู้ใช้ยังได้ไฟล์เดิม · ใช้เลขเดียวทุกไฟล์ เพราะ js/main.js (versionedUrl)
    // และ feature bundle ของ Now.js ติดเลขของตัวเองให้ไฟล์อื่นต่อ
    $assetsTime = 0;
    foreach (['Now/dist/*', 'Now/css/*.css', 'css/*.css', 'js/*.js', 'modules/*/*.js', 'modules/*/*.css', 'templates/*/styles.css'] as $pattern) {
        foreach (glob(__DIR__.'/'.$pattern) ?: [] as $file) {
            $assetsTime = max($assetsTime, (int) filemtime($file));
        }
    }
    $reversion = rawurlencode((string) ($cfg['reversion'] ?? '')).'.'.$assetsTime;
    // เก็บเป็น HTML (Text::htmlText) — ทำเป็นข้อความล้วนแบบ Text::plainText() ก่อน escape ด้านล่าง
    // ไม่อย่างนั้น "A &amp; B" จะถูก escape ซ้ำเป็น &amp;amp;
    $plain = fn($html) => trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $webTitle = $plain($cfg['web_title'] ?? 'Admin System');
    $webDescription = $plain($cfg['web_description'] ?? 'Admin panel to manage site contents and settings.');
    $themeColor = (string) ($cfg['theme']['--color-primary'] ?? '') ?: '#4f46e5';

    /*
     * ภาษาของหน้า — ต้องอยู่บน <html lang> ตั้งแต่ HTML ตัวแรกที่ส่งออกไป
     *
     * ⚠️ Now/js/I18nManager.js อ่าน document.documentElement.lang เป็นตัวตัดสินภาษา
     * (loadInitialLocale) ไม่มี lang = ใช้ defaultLocale ของตัวเอง ซึ่งคือ 'en'
     * ผู้เยี่ยมชมที่ยังไม่เคยเลือกภาษา (หน้าร้านออนไลน์ · หน้าล็อกอิน) จึงเห็นหน้าเว็บ
     * เป็นภาษาอังกฤษทั้งหน้า ทั้งที่ไซต์ตั้งเป็นภาษาไทย และคำแปลมีครบอยู่แล้ว
     *
     * ลำดับเดียวกับ Kotchasan\Language::name() : ?lang= → คุกกี้ my_lang → INIT_LANGUAGE
     * → ภาษาแรกที่ติดตั้งไว้ (ที่นี่อ่านจากโฟลเดอร์ language/ ตรง ๆ เพราะ index.php
     * ยังไม่ได้โหลดเฟรมเวิร์กตอนพิมพ์ <html>)
     */
    $installed = [];
    foreach (glob('language/*.php') ?: [] as $file) {
        $name = basename($file, '.php');
        if (preg_match('/^[a-z]{2}$/', $name)) {
            $installed[] = $name;
        }
    }
    $pageLang = '';
    foreach ([$_GET['lang'] ?? '', $_COOKIE['my_lang'] ?? ''] as $candidate) {
        if (is_string($candidate) && preg_match('/^[a-z]{2}$/', $candidate) && in_array($candidate, $installed, true)) {
            $pageLang = $candidate;
            break;
        }
    }
    if ($pageLang === '') {
        // load.php ประกาศ INIT_LANGUAGE ไว้ แต่ยังไม่ถูก include ตอนนี้ — อ่านค่าจากไฟล์
        if (preg_match("/define\\('INIT_LANGUAGE',\\s*'([a-z]+)'\\)/", (string) @file_get_contents('load.php'), $m)
            && $m[1] !== 'auto' && in_array($m[1], $installed, true)) {
            $pageLang = $m[1];
        } else {
            $pageLang = $installed[0] ?? 'th';
        }
    }
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($pageLang, ENT_QUOTES); ?>">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($webTitle, ENT_QUOTES); ?></title>
  <meta name="description" content="<?php echo htmlspecialchars($webDescription, ENT_QUOTES); ?>">

  <!-- Framework CSS -->
  <link rel="stylesheet" href="Now/dist/now.core.min.css?v=<?php echo $reversion; ?>">
  <link rel="stylesheet" href="Now/css/fonts.css?v=<?php echo $reversion; ?>">
  <!-- Custom CSS -->
  <link rel="stylesheet" href="css/styles.css?v=<?php echo $reversion; ?>">

  <link rel="icon" type="image/svg+xml" href="images/favicon.svg?v=<?php echo $reversion; ?>">
  <!-- PWA -->
  <link rel="manifest" href="manifest.php?v=<?php echo $reversion; ?>">
  <meta name="theme-color" content="<?php echo htmlspecialchars($themeColor, ENT_QUOTES); ?>">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($webTitle, ENT_QUOTES); ?>">
  <link rel="apple-touch-icon" href="images/web-app-manifest-192x192.png">
</head>

<body>
  <main id="main" role="main">
    <!-- Main Content -->
  </main>

  <!-- Framework Scripts -->
  <script src="Now/dist/now.core.min.js?v=<?php echo $reversion; ?>"></script>
  <script src="Now/dist/now.table.min.js?v=<?php echo $reversion; ?>"></script>
  <script src="Now/dist/now.graph.min.js?v=<?php echo $reversion; ?>"></script>
  <!-- ServiceWorkerManager is not part of now.core.min.js, so it loads
       separately and must come before js/main.js, which calls its init() -->
  <script src="Now/dist/now.serviceworker.min.js?v=<?php echo $reversion; ?>"></script>

  <!-- App Scripts -->

  <?php
      $skipModules = ['index'];
      foreach (['modules'] as $dir) {
          $path = __DIR__.'/'.$dir;
          if (is_dir($path)) {
              foreach (scandir($path) as $name) {
            if ($name[0] !== '.' && !in_array($name, $skipModules, true)) {
                if (is_file($path.'/'.$name.'/admin.js')) {
                    echo '<script src="'.$dir.'/'.$name.'/admin.js?v='.$reversion.'"></script>'."\n";
                }
                if (is_file($path.'/'.$name.'/styles.css')) {
                    echo '<link rel="stylesheet" href="'.$dir.'/'.$name.'/styles.css?v='.$reversion.'">'."\n";
                }
                if (is_file('templates/'.$name.'/styles.css')) {
                    echo '<link rel="stylesheet" href="templates/'.$name.'/styles.css?v='.$reversion.'">'."\n";
                }
            }
              }
          }
      }
  ?>

  <!-- App Scripts -->
  <script src="js/main.js?v=<?php echo $reversion; ?>"></script>
  <script src="js/global.js?v=<?php echo $reversion; ?>"></script>
</body>

</html>
