<?php
require_once __DIR__ . '/manage/config.php';
require_once __DIR__ . '/manage/lib/icons.php';
$db = getDB();
$services = $db->query("SELECT * FROM services WHERE active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Scags Exterior Services | Great Service at a Great Price</title>
<meta name="description" content="Professional exterior services for homes and businesses in Plant City, Florida and surrounding areas.">
<?= iconStylesheetTags(serviceIconSetsUsed(array_column($services, 'icon')), 'manage/assets/vendor') ?>
<style>
:root{--navy:#031329;--navy2:#061d3d;--blue:#0878ed;--cyan:#21a5ff;--ink:#071a35;--muted:#5c6b7f;--white:#fff}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;font-family:Arial,Helvetica,sans-serif;color:var(--ink);background:#f4f7fb}a{color:inherit;text-decoration:none}.wrap{width:min(1240px,92%);margin:auto}
header{background:#020d1d;color:white;position:sticky;top:0;z-index:10;border-bottom:1px solid #15375e}.nav{height:94px;display:flex;align-items:center;justify-content:space-between;gap:24px}.brand{display:flex;flex-direction:column;line-height:.9;font-weight:900;letter-spacing:-2px;font-size:38px;color:#f5f8ff;text-shadow:0 2px 0 #73849b}.brand small{font-size:13px;letter-spacing:2px;color:#18a0ff;margin-top:9px;text-shadow:none}.links{display:flex;gap:28px;font-size:13px;font-weight:800}.links a:hover{color:#36aaff}.phone{color:#27a4ff;font-weight:800;font-size:19px;white-space:nowrap}.btn{display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(120deg,#0875ef,#1456ce);color:#fff;padding:15px 24px;border-radius:7px;font-weight:800;border:0;cursor:pointer;box-shadow:0 8px 20px #001b4c33}.hero{position:relative;overflow:hidden;background:radial-gradient(ellipse at 73% 25%,#164e7e 0,#0a2a4c 28%,#04162d 68%,#020c1a 100%);color:#fff;padding:65px 0 75px}.hero:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,#020d1de8 0%,#04172be0 48%,#04172b88 100%)}.hero:after{content:"";position:absolute;width:700px;height:700px;border:2px solid #1d91eb33;border-radius:50%;right:-120px;top:-250px;box-shadow:0 0 0 40px #1d91eb12,0 0 0 100px #1d91eb0a}.hero-grid{position:relative;z-index:1;display:grid;grid-template-columns:1.1fr .9fr;gap:46px;align-items:center}.eyebrow{color:#20a1ff;font-weight:900;letter-spacing:.7px;font-size:19px}.hero h1{font-size:clamp(38px,5vw,64px);line-height:.98;margin:18px 0 12px;letter-spacing:-1.5px;max-width:650px}.slogan{font-size:clamp(24px,3vw,36px);font-style:italic;color:#24a4ff;font-weight:700;margin:0 0 22px}.intro{font-size:17px;line-height:1.6;color:#e2eaf5;max-width:530px}.trust{margin-top:24px;font-size:13px;font-weight:800;letter-spacing:.5px}.form-card{background:#03152cf2;border:1px solid #1689ff;border-radius:14px;padding:25px;box-shadow:0 20px 50px #0007}.form-card h2{text-align:center;color:white;font-size:28px;margin:0 0 22px}.form-card h2:after{content:"";display:block;width:105px;height:3px;background:#148cff;margin:12px auto 0;border-radius:4px}.field{width:100%;padding:14px 15px;margin:0 0 10px;border:1px solid #d6deea;border-radius:6px;background:white;color:#27364a;font:15px Arial}.form-card textarea{height:90px;resize:vertical}.form-card .btn{width:100%;font-size:15px}.privacy{text-align:center;color:#aab9cc;font-size:12px;margin:13px 0 0}.services{padding:48px 0 54px;background:#f5f8fc}.section-kicker{text-align:center;color:#086ce0;font-size:13px;font-weight:900;letter-spacing:.7px}.services h2{text-align:center;font-size:34px;margin:8px 0 30px}.cards{display:grid;grid-template-columns:repeat(6,1fr);gap:16px}.service{background:#fff;border-radius:11px;overflow:hidden;box-shadow:0 5px 18px #071a3514;border:1px solid #e1e8f1;text-align:center}.service .visual{height:110px;background:linear-gradient(140deg,#0b3c69,#168fe9);display:grid;place-items:center;color:#fff;font-size:34px}.service:nth-child(2n) .visual{background:linear-gradient(140deg,#082443,#1677c9)}.service strong{display:block;padding:15px 8px;font-size:13px;min-height:60px;text-transform:uppercase;text-wrap:balance}.benefits{background:#031329;color:#fff;padding:28px 0}.benefit-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:22px}.benefit{display:flex;gap:14px;align-items:center}.benefit .ico{font-size:31px;color:#3b9fff}.benefit b{display:block;font-size:14px;margin-bottom:5px}.benefit span{font-size:12px;color:#d0dbea;line-height:1.45}footer{padding:25px 0;text-align:center;color:#66758a;font-size:13px;background:#fff}
@media(max-width:950px){.links{display:none}.hero-grid{grid-template-columns:1fr}.cards{grid-template-columns:repeat(3,1fr)}.nav{height:78px}.phone{font-size:15px}.benefit-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:560px){.brand{font-size:30px}.phone{display:none}.hero{padding:42px 0}.form-card{padding:18px}.cards{grid-template-columns:repeat(2,1fr)}.benefit-grid{grid-template-columns:1fr}.services h2{font-size:28px}}
.service .visual i,.service .visual .icon-glyph{display:grid;place-items:center;width:68px;height:68px;border-radius:50%;background:#0b66d6;border:3px solid #fff;box-shadow:0 4px 12px #0003;font-size:32px;line-height:1;font-style:normal}.service .visual .icon-glyph{font-size:30px}
</style>
</head>
<body>
<header><div class="wrap nav"><a class="brand" href="#home">SCAGS<small>EXTERIOR SERVICES</small></a><nav class="links"><a href="#home">HOME</a><a href="#services">SERVICES</a><a href="#about">ABOUT US</a><a href="#contact">CONTACT</a></nav><a class="phone" href="tel:8137500807">☎ (813) 750-0807</a><a class="btn" href="#contact">GET A QUOTE</a></div></header>
<main>
<section class="hero" id="home"><div class="wrap hero-grid"><div><div class="eyebrow">PROTECT. ENHANCE. IMPRESS.</div><h1>EXTERIOR CLEANING &amp; PROPERTY SERVICES</h1><p class="slogan">Great service at a great price.</p><p class="intro">Professional exterior services for homes and businesses. From pressure washing to landscaping and more, we help keep your property looking its best.</p><a class="btn" href="#contact">GET A FREE QUOTE&nbsp; →</a><div class="trust">✓ &nbsp; FULLY INSURED &amp; RELIABLE</div></div>
<div class="form-card" id="contact"><h2>How can we help you?</h2><form id="quoteForm"><select class="field" name="service" id="service" required><option value="" selected disabled>Select a service</option><?php foreach ($services as $svc): ?><option><?= htmlspecialchars($svc['name'], ENT_QUOTES) ?></option><?php endforeach; ?><option>Ask a general question</option></select><input class="field" name="name" id="name" placeholder="Full Name" required><input class="field" name="phone" id="phone" type="tel" placeholder="Phone Number" required><input class="field" name="email" id="email" type="email" placeholder="Email Address"><input class="field" name="address" id="address" placeholder="Property Address (Optional)"><textarea class="field" name="message" id="message" placeholder="Tell us about your project..."></textarea><button class="btn" type="submit" id="submitBtn">➤ &nbsp; SEND REQUEST</button><p class="privacy">🔒 We respect your privacy. Your information is secure.</p><p id="formError" style="color:#ff6b6b;text-align:center;font-size:13px;margin:8px 0 0;display:none"></p></form></div></div></section>
<section class="services" id="services"><div class="wrap"><div class="section-kicker">COMPLETE EXTERIOR SOLUTIONS</div><h2>SERVICES WE PROVIDE</h2><div class="cards"><?php foreach ($services as $svc): ?><article class="service"><div class="visual"><?= renderServiceIcon($svc['icon'] ?? '') ?></div><strong><?= htmlspecialchars($svc['name'], ENT_QUOTES) ?></strong></article><?php endforeach; ?></div></div></section>
<section class="benefits" id="about"><div class="wrap benefit-grid"><div class="benefit"><div class="ico">⬡</div><div><b>FULLY INSURED</b><span>Your property is protected with full insurance coverage.</span></div></div><div class="benefit"><div class="ico">✥</div><div><b>QUALITY GUARANTEED</b><span>We stand behind our work and take pride in the details.</span></div></div><div class="benefit"><div class="ico">◷</div><div><b>ON TIME &amp; RELIABLE</b><span>We show up when we say we will and get the job done right.</span></div></div><div class="benefit"><div class="ico">＄</div><div><b>GREAT SERVICE AT A GREAT PRICE</b><span>Top-quality service at competitive prices.</span></div></div></div></section>
</main><footer><div class="wrap">Scags Exterior Services · Plant City, Florida · <a href="tel:8137500807">813-750-0807</a> </div></footer>
<div id="successModal" style="display:none;position:fixed;inset:0;background:#000a;z-index:999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:14px;padding:40px 36px;max-width:420px;width:90%;text-align:center;box-shadow:0 20px 60px #0005">
    <div style="font-size:52px;margin-bottom:12px">✅</div>
    <h3 style="margin:0 0 10px;font-size:24px;color:#031329">Request Sent!</h3>
    <p style="color:#5c6b7f;margin:0 0 24px;line-height:1.6">Thank you! We received your request and will be in touch shortly.</p>
    <button onclick="document.getElementById('successModal').style.display='none'" style="background:linear-gradient(120deg,#0875ef,#1456ce);color:#fff;border:0;padding:14px 32px;border-radius:7px;font-size:15px;font-weight:800;cursor:pointer">Close</button>
  </div>
</div>
<script>
document.getElementById('quoteForm').addEventListener('submit', function(e) {
    e.preventDefault();
    var btn = document.getElementById('submitBtn');
    var errEl = document.getElementById('formError');
    btn.disabled = true;
    btn.textContent = 'Sending…';
    errEl.style.display = 'none';

    var data = new FormData(this);

    fetch('submit.php', { method: 'POST', body: data })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.success) {
                document.getElementById('quoteForm').reset();
                var modal = document.getElementById('successModal');
                modal.style.display = 'flex';
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) modal.style.display = 'none';
                });
            } else {
                errEl.textContent = res.message || 'Something went wrong. Please try again.';
                errEl.style.display = 'block';
            }
        })
        .catch(function() {
            errEl.textContent = 'Connection error. Please try again or call us directly.';
            errEl.style.display = 'block';
        })
        .finally(function() {
            btn.disabled = false;
            btn.innerHTML = '➤ &nbsp; SEND REQUEST';
        });
});
</script>
</body></html>
