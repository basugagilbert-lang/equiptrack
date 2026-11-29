<?php
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/includes/config.php';
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$student = [
    'name' => 'Gelbert G. Basuga',
    'age' => '22 years old',
    'address' => 'Sto. Niño, Bontoc, Southern Leyte',
    'email' => 'basugagelbert@gmail.com',
    'phones' => '09368238352 / 09125133022',
    'course' => 'Information Technology',
    'year' => '3rd Year',
];
$skills = ['HTML', 'CSS', 'JavaScript', 'PHP', 'MySQL', 'Java Programming', 'Database Management', 'Basic Computer Troubleshooting'];
$projects = [
    ['icon' => 'bi-window', 'title' => 'Website development', 'description' => 'School website projects focused on page structure, styling, and creating straightforward experiences for users.', 'tags' => ['HTML', 'CSS', 'JavaScript']],
    ['icon' => 'bi-cpu', 'title' => 'Basic system development', 'description' => 'Course activities building simple systems and practicing how application features support user needs.', 'tags' => ['PHP', 'Programming']],
    ['icon' => 'bi-database', 'title' => 'Database activities', 'description' => 'Practice with database tables, queries, and organizing information for use in an application.', 'tags' => ['MySQL', 'Database design']],
    ['icon' => 'bi-code-slash', 'title' => 'Programming exercises', 'description' => 'Programming tasks and Java exercises that strengthen logic, fundamentals, and problem-solving.', 'tags' => ['Java', 'Problem-solving']],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Student profile of Gelbert G. Basuga, a third-year Information Technology student.">
  <title>My Profile | Gelbert G. Basuga</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/profile.css?v=<?= e(filemtime($appRoot . '/assets/profile.css')) ?>">
</head>
<body class="profile-body">
<header class="profile-header">
  <a class="profile-brand" href="index.php"><span class="profile-brand-mark">E</span><span>EquipTrack<small>STUDENT PROFILE</small></span></a>
  <nav aria-label="Main navigation"><a href="index.php"><i class="bi bi-house-door" aria-hidden="true"></i> Home</a><a class="active" href="about.php" aria-current="page">My Profile</a><a class="profile-login" href="login.php">Log in <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></nav>
</header>
<main class="profile-dashboard">
  <div class="profile-page-heading"><div><p class="profile-kicker">STUDENT PORTFOLIO</p><h1>My Profile</h1><p>Personal information, skills, and learning experience.</p></div><a class="profile-contact-button" href="mailto:<?= e($student['email']) ?>"><i class="bi bi-envelope" aria-hidden="true"></i> Contact me</a></div>

  <section class="profile-hero-card" aria-label="Student introduction">
    <div class="profile-photo-wrap"><img src="assets/gelbert-basuga-profile.jfif" alt="Profile photo of Gelbert G. Basuga"></div>
    <div class="profile-hero-info"><span class="profile-status"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i> STUDENT</span><h2><?= e($student['name']) ?></h2><p class="profile-course"><?= e($student['course']) ?></p>
      <div class="profile-hero-meta"><span><i class="bi bi-person-vcard" aria-hidden="true"></i> <?= e($student['year']) ?></span><span><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($student['address']) ?></span><a href="mailto:<?= e($student['email']) ?>"><i class="bi bi-envelope" aria-hidden="true"></i> <?= e($student['email']) ?></a></div>
    </div>
    <div class="profile-hero-mark"><i class="bi bi-code-slash" aria-hidden="true"></i><span>INFORMATION<br>TECHNOLOGY</span></div>
  </section>

  <div class="profile-main-grid">
    <section class="profile-card personal-card">
      <div class="profile-card-heading"><span class="profile-card-icon"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></span><div><h2>Personal information</h2><p>Contact and education details</p></div></div>
      <dl class="personal-details">
        <div><dt><i class="bi bi-person" aria-hidden="true"></i> Full name</dt><dd><?= e($student['name']) ?></dd></div>
        <div><dt><i class="bi bi-calendar3" aria-hidden="true"></i> Age</dt><dd><?= e($student['age']) ?></dd></div>
        <div><dt><i class="bi bi-envelope" aria-hidden="true"></i> Email</dt><dd><a href="mailto:<?= e($student['email']) ?>"><?= e($student['email']) ?></a></dd></div>
        <div><dt><i class="bi bi-telephone" aria-hidden="true"></i> Contact number</dt><dd><?= e($student['phones']) ?></dd></div>
        <div><dt><i class="bi bi-geo-alt" aria-hidden="true"></i> Address</dt><dd><?= e($student['address']) ?></dd></div>
        <div><dt><i class="bi bi-mortarboard" aria-hidden="true"></i> Course / year level</dt><dd><?= e($student['course']) ?> · <?= e($student['year']) ?></dd></div>
      </dl>
    </section>

    <section class="profile-card about-card">
      <div class="profile-card-heading"><span class="profile-card-icon yellow-icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></span><div><h2>About me</h2><p>A little about my interests</p></div></div>
      <p class="about-description">I am a third-year Information Technology student interested in technology, programming, and web development. I enjoy learning how digital systems work, building school projects, and improving my skills through hands-on practice. I am always open to learning new tools and finding practical ways to use technology.</p>
      <div class="interest-list"><span>Technology</span><span>Programming</span><span>Web development</span></div>
    </section>
  </div>

  <section class="profile-card skills-card" id="skills">
    <div class="profile-card-heading"><span class="profile-card-icon yellow-icon"><i class="bi bi-tools" aria-hidden="true"></i></span><div><h2>Technical skills</h2><p>Technologies and fundamentals I am developing</p></div></div>
    <div class="skills-grid"><?php foreach ($skills as $index => $skill): ?><div class="skill-item"><span class="skill-count"><?= sprintf('%02d', $index + 1) ?></span><span><?= e($skill) ?></span><i class="bi bi-check2" aria-hidden="true"></i></div><?php endforeach; ?></div>
  </section>

  <section class="profile-card projects-card" id="projects">
    <div class="profile-card-heading"><span class="profile-card-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span><div><h2>Experiences and projects</h2><p>School work and hands-on practice</p></div></div>
    <div class="projects-grid"><?php foreach ($projects as $index => $project): ?><article class="project-item"><div class="project-topline"><span class="project-icon"><i class="bi <?= e($project['icon']) ?>" aria-hidden="true"></i></span><span class="project-index">PROJECT <?= sprintf('%02d', $index + 1) ?></span></div><h3><?= e($project['title']) ?></h3><p><?= e($project['description']) ?></p><div class="project-tags"><?php foreach ($project['tags'] as $tag): ?><span><?= e($tag) ?></span><?php endforeach; ?></div></article><?php endforeach; ?></div>
  </section>

  <section class="career-card" id="career">
    <span class="career-icon"><i class="bi bi-signpost-2" aria-hidden="true"></i></span>
    <div><p class="profile-kicker">CAREER OBJECTIVE</p><h2>Growing into a capable IT professional</h2><p>My goal is to become a successful IT professional by strengthening my technical skills, gaining practical experience, and creating reliable solutions that help people. I am committed to continuous learning and working well with others.</p></div>
    <a href="mailto:<?= e($student['email']) ?>" aria-label="Email Gelbert"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
  </section>
</main>
<footer class="profile-footer"><a href="index.php">EquipTrack</a><span>Student portfolio</span><a href="mailto:<?= e($student['email']) ?>"><?= e($student['email']) ?></a></footer>
</body>
</html>
