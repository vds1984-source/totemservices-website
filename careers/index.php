<?php
declare(strict_types=1);
require_once __DIR__ . '/jobs-lib.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function pretty($value): string { return ucfirst(strtolower(str_replace('_',' ',(string)$value))); }
function placement(array $j): string {
    $loc = trim((string)($j['location'] ?? ''));
    if (!$loc && in_array($j['slug'], ['seo-executive','digital-marketing-creative-intern'], true)
        && ($j['workMode'] ?? '') === 'ON_SITE') $loc = 'Kurukshetra';
    return implode(' · ', array_filter([$loc, pretty($j['workMode'] ?? ''), pretty($j['type'] ?? '')]));
}
function jobCopy(string $copy): string {
    $output = '';
    $inside = false;
    foreach (preg_split('/\R/u', trim($copy)) as $line) {
        $line = trim($line);
        if (preg_match('/^(?:•|-|\*)\s+(.+)/u', $line, $m)) {
            if (!$inside) $output .= '<ul>';
            $inside = true;
            $output .= '<li>'.esc($m[1]).'</li>';
            continue;
        }
        if ($inside) { $output .= '</ul>'; $inside = false; }
        if (!$line) continue;
        if (preg_match('/^[A-Z][A-Z &\/,]{4,70}$/', $line)) {
            $output .= '<h2>'.esc(ucfirst(strtolower($line))).'</h2>';
        } else {
            $output .= '<p>'.esc($line).'</p>';
        }
    }
    return $output.($inside ? '</ul>' : '');
}
function question(int $i, array $field): void {
    $id = 'field_'.$i;
    $kind = strtolower($field['type'] ?? 'text');
    $label = trim((string)($field['label'] ?? ''));
    $label = preg_replace('/^Question label — copy exactly\s+Type\s+Req\s+/u', '', $label);
    $req = !empty($field['required']);
    $required = $req ? ' required' : '';
    $cvLink = $kind === 'text' && preg_match('/upload.*(?:CV|resum)/i', $label);
    if ($cvLink) $label = 'Link to your CV';
    $label = preg_replace('/\s*\(optional\)\s*$/i', '', $label);
    echo '<div class="question"><label for="'.$id.'">'.esc($label).($req ? ' <span aria-hidden="true">*</span>' : ' <small>(optional)</small>').'</label>';
    $attr = ' id="'.$id.'" name="'.$id.'"'.$required;
    if ($kind === 'select') {
        echo '<select'.$attr.'><option value="">Select an answer</option>';
        foreach (($field['options'] ?? []) as $opt) {
            if (is_string($opt)) echo '<option value="'.esc($opt).'">'.esc($opt).'</option>';
        }
        echo '</select>';
    } elseif ($kind === 'textarea') {
        echo '<textarea'.$attr.' rows="3" maxlength="3000"></textarea>';
    } elseif ($kind === 'file') {
        echo '<input type="file"'.$attr.' accept=".pdf,.doc,.docx" aria-describedby="'.$id.'-help"><small id="'.$id.'-help">PDF, DOC or DOCX, up to 5 MB. Leave out identity documents and bank details.</small>';
    } else {
        $type = ['email'=>'email','phone'=>'tel','number'=>'number'][$kind] ?? 'text';
        echo '<input'.$attr.' type="'.$type.'" maxlength="1500"'.($cvLink ? ' placeholder="https://…" inputmode="url"' : '').'>';
    }
    echo '</div>';
}
$slug = $_GET['job'] ?? '';
$items = [];
$job = null;
$status = 200;
try {
    if ($slug === '') $items = totemFetchJobs();
    elseif (!validJobSlug($slug)) $status = 404;
    else {
        $job = totemFetchJob($slug);
        if (!$job) $status = 404;
        elseif (($job['status'] ?? '') !== 'OPEN') $status = 410;
    }
} catch (Throwable $e) { $status = 503; }
if ($status !== 200) {
    http_response_code($status);
    header('X-Robots-Tag: noindex, follow');
    if ($status === 503) header('Retry-After: 120');
}
$template = file_get_contents(__DIR__.'/index.html');
$mainStart = strpos($template, '<main id="careers">');
$head = substr($template, 0, $mainStart);
$tail = substr($template, strpos($template, '</main>', $mainStart) + 7);
if ($job && $status === 200) {
    $jobTitle = (string)$job['title'];
    $url = 'https://totemservices.org/careers/'.$job['slug'].'/';
    $title = $jobTitle.' | Careers at Totem';
    $summary = 'Apply for '.$jobTitle.' at Totem. '.placement($job).'. Read the responsibilities, skills and application questions.';
    $head = str_replace(['https://totemservices.org/careers/','Jobs at Totem in Kurukshetra | Careers','See current vacancies at Totem in Kurukshetra. Read the job description, check the pay range and apply directly for a creative, marketing or operations role.'],[esc($url),esc($title),esc($summary)],$head);
    $jobPosting = [
        '@context'=>'https://schema.org','@type'=>'JobPosting','title'=>$jobTitle,
        'description'=>jobCopy($job['description'] ?? ''),'url'=>$url,
        'hiringOrganization'=>['@type'=>'Organization','name'=>'Totem Management & Consultancy Pvt. Ltd.','sameAs'=>'https://totemservices.org/','logo'=>'https://totemservices.org/assets/logo.png']
    ];
    if (!empty($job['createdAt'])) $jobPosting['datePosted'] = substr($job['createdAt'],0,10);
    if (!empty($job['type'])) $jobPosting['employmentType'] = $job['type'];
    if (stripos(placement($job),'Kurukshetra') !== false) {
        $jobPosting['jobLocation'] = ['@type'=>'Place','address'=>['@type'=>'PostalAddress','addressLocality'=>'Kurukshetra','addressRegion'=>'Haryana','addressCountry'=>'IN']];
    }
    if (isset($jobPosting['datePosted'],$jobPosting['jobLocation']) && $jobPosting['description'] !== '') {
        $json = json_encode($jobPosting,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE);
        $head = str_replace('</head>', '<script type="application/ld+json">'.$json.'</script></head>', $head);
    }
}
echo $head;
?>
<main id="careers">
<?php if ($status !== 200): ?>
<section class="jobsHero"><div class="wrap">
  <div class="eyebrow">Careers at Totem</div>
  <h1><?= $status === 503 ? 'We couldn’t load the openings' : ($status === 410 ? 'Applications have closed' : 'This role is unavailable') ?></h1>
  <p><?= $status === 503 ? 'Please try again in a few minutes.' : 'You can still explore the positions we’re hiring for.' ?></p>
  <a class="btn" href="/careers/">Check current openings</a>
</div></section>
<?php elseif ($slug === ''): ?>
<section class="jobsHero"><div class="wrap">
  <div class="eyebrow">Careers at Totem</div>
  <h1>Work with us in Kurukshetra</h1>
  <p>Our team films on location, designs brands, builds websites and runs campaigns for local businesses. Find a role that fits your work.</p>
</div></section>
<section class="vacancies wrap" aria-labelledby="jobsHeading">
  <div class="jobTop"><h2 id="jobsHeading">Open positions <span id="count" aria-live="polite"><?=count($items)?></span></h2>
  <?php if ($items): ?><div class="roleSearch" hidden><label for="role-filter">Find a role</label><input type="search" id="role-filter" placeholder="Try video, SEO or sales" autocomplete="off"></div><?php endif; ?></div>
  <?php if (!$items): ?><p>There are no openings at the moment. Please check back later.</p><?php endif; ?>
  <p id="no-matches" hidden>No matching roles. <button type="button" id="clear-filter">Show all positions</button></p>
  <div id="roles">
  <?php foreach ($items as $j): if (($j['status'] ?? '') !== 'OPEN' || !validJobSlug($j['slug'] ?? '')) continue; ?>
    <a class="role" href="/careers/<?=esc($j['slug'])?>/" data-department="<?=esc($j['department'] ?? '')?>">
      <div><h3><?=esc($j['title'])?></h3><span><?=esc(placement($j))?></span></div>
      <strong><?=esc($j['salaryRange'] ?? '')?></strong>
      <span class="viewRole">View role <span aria-hidden="true">↗</span></span>
    </a>
  <?php endforeach; ?>
  </div>
</section>
<?php else: ?>
<section class="jobsHero jobDetail"><div class="wrap">
  <a href="/careers/" class="backJobs">← All open positions</a>
  <h1><?=esc($jobTitle)?></h1>
  <p><?=esc(placement($job))?></p>
  <?php if (!empty($job['salaryRange'])): ?><strong><?=esc($job['salaryRange'])?></strong><?php endif; ?>
  <a class="btn" href="#apply">Apply for this role ↓</a>
</div></section>
<div class="wrap jobGrid">
  <article class="jobCopy"><?=jobCopy($job['description'] ?? '')?></article>
  <section id="apply" aria-labelledby="apply-title">
    <h2 id="apply-title">Apply for this role</h2>
    <form id="job-form" action="/careers/apply.php" method="post" enctype="multipart/form-data">
      <input type="hidden" name="slug" value="<?=esc($job['slug'])?>">
      <p class="introForm">Fields marked * are required. You can apply without an account.</p>
      <div class="question"><label for="full-name">Full name *</label><input type="text" name="fullName" id="full-name" maxlength="120" autocomplete="name" required></div>
      <div class="question"><label for="job-email">Email address *</label><input type="email" name="email" id="job-email" maxlength="200" autocomplete="email" required></div>
      <div class="question"><label for="job-phone">Phone number <small>(optional)</small></label><input type="tel" name="phone" id="job-phone" maxlength="25" autocomplete="tel"></div>
      <?php foreach (($job['formFields'] ?? []) as $i=>$question) question((int)$i,$question); ?>
      <p class="dataNote">Totem’s hiring team will use your details to review your application and contact you about this role. <a href="/privacy-policy/">Privacy policy</a></p>
      <button class="btn" type="submit" disabled>Submit application</button>
      <noscript>Please enable JavaScript to submit your application.</noscript>
    </form>
    <p id="job-status" role="status" tabindex="-1" hidden></p>
  </section>
</div>
<?php endif; ?>
</main>
<?= $tail ?>
