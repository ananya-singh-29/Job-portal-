-- =====================================================================
--  Job & Internship Portal - Database Schema + Sample Data
--  Import this file in MAMP phpMyAdmin (http://localhost/phpMyAdmin)
--  Engine: InnoDB, Charset: utf8mb4 (supports full Unicode incl. Hindi)
-- =====================================================================

DROP DATABASE IF EXISTS job_portal;
CREATE DATABASE job_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE job_portal;

-- ---------------------------------------------------------------------
-- 1) USERS : every account (student / employer / admin)
--    role   -> decides which dashboard the user sees
--    status -> 'blocked' users cannot log in
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100)  NOT NULL,
    email         VARCHAR(150)  NOT NULL,
    password_hash VARCHAR(255)  NOT NULL,          -- created with password_hash()
    role          ENUM('student','employer','admin') NOT NULL DEFAULT 'student',
    status        ENUM('active','blocked')        NOT NULL DEFAULT 'active',
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)              -- one account per email
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 2) STUDENT_PROFILES : extra info for students (1-to-1 with users)
--    resume_file holds the RENAMED pdf stored in /uploads/resumes/
-- ---------------------------------------------------------------------
CREATE TABLE student_profiles (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    phone       VARCHAR(15)  DEFAULT NULL,
    education   TEXT         DEFAULT NULL,         -- e.g. "B.Tech CSE, VTU 2025"
    skills      TEXT         DEFAULT NULL,         -- e.g. "PHP, MySQL, JavaScript"
    resume_file VARCHAR(255) DEFAULT NULL,         -- filename only, never a URL
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_profile_user (user_id),          -- one profile per student
    CONSTRAINT fk_profile_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 3) COMPANIES : employer's company profile
--    status must be 'approved' before their listings become public
-- ---------------------------------------------------------------------
CREATE TABLE companies (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    company_name VARCHAR(120) NOT NULL,
    description  TEXT         DEFAULT NULL,
    location     VARCHAR(100) DEFAULT NULL,
    website      VARCHAR(150) DEFAULT NULL,
    status       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_company_user (user_id),          -- one company per employer
    CONSTRAINT fk_company_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 4) CATEGORIES : job categories shown on the home page
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    UNIQUE KEY uq_category_name (name),
    UNIQUE KEY uq_category_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 5) JOBS : a job OR an internship listing (type column tells them apart)
--    Public visibility rule (used in every public query):
--        j.status = 'open'  AND  c.status = 'approved'  AND  j.deadline >= CURDATE()
--    New listings start as 'pending' and become 'open' only after admin approval
-- ---------------------------------------------------------------------
CREATE TABLE jobs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id  INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    title       VARCHAR(150) NOT NULL,
    description TEXT         NOT NULL,
    location    VARCHAR(100) NOT NULL,
    type        ENUM('job','internship') NOT NULL DEFAULT 'job',
    salary      VARCHAR(80)  DEFAULT NULL,         -- free text: "₹5-7 LPA" / "₹15,000/month"
    deadline    DATE         NOT NULL,
    status      ENUM('open','closed','pending') NOT NULL DEFAULT 'pending',
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_jobs_status (status),
    KEY idx_jobs_type (type),
    CONSTRAINT fk_job_company  FOREIGN KEY (company_id)
        REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_job_category FOREIGN KEY (category_id)
        REFERENCES categories(id) ON DELETE RESTRICT   -- block deleting a used category
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 6) APPLICATIONS : a student applying to a listing
--    UNIQUE (job_id, student_id)  => a student can apply only ONCE per listing
-- ---------------------------------------------------------------------
CREATE TABLE applications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id     INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    status     ENUM('applied','shortlisted','rejected','selected')
               NOT NULL DEFAULT 'applied',
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_application (job_id, student_id),  -- enforces "apply once"
    CONSTRAINT fk_app_job FOREIGN KEY (job_id)
        REFERENCES jobs(id) ON DELETE CASCADE,
    CONSTRAINT fk_app_student FOREIGN KEY (student_id)
        REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 7) SAVED JOBS : a student bookmarking a listing
--    UNIQUE (job_id, student_id)  => a student can save a job only ONCE
-- ---------------------------------------------------------------------
CREATE TABLE saved_jobs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    job_id     INT UNSIGNED NOT NULL,
    saved_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_saved (job_id, student_id),        -- no duplicate bookmarks
    CONSTRAINT fk_saved_student FOREIGN KEY (student_id)
        REFERENCES users(id) ON DELETE CASCADE,      -- deleting a user drops their bookmarks
    CONSTRAINT fk_saved_job FOREIGN KEY (job_id)
        REFERENCES jobs(id) ON DELETE CASCADE        -- deleting a job drops its bookmarks
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 8) NOTIFICATIONS : in-app messages shown by the bell in the navbar
--    is_read = 0 -> unread (counted in the red badge)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,                -- WHO receives it
    type       VARCHAR(30)  NOT NULL,                -- status / application / approval
    message    VARCHAR(255) NOT NULL,                -- what happened
    link       VARCHAR(190) NOT NULL DEFAULT '',     -- page it leads to
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_user (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE       -- deleting a user drops their alerts
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
--  SAMPLE DATA
--  Demo password for ALL sample accounts:  password123
--  (same password_hash string is reused below - fine for demo data)
-- =====================================================================

-- ---- Categories (8) ----
INSERT INTO categories (id, name, slug) VALUES
(1, 'Software Development',    'software-development'),
(2, 'Data Science',            'data-science'),
(3, 'Digital Marketing',       'digital-marketing'),
(4, 'UI/UX Design',            'ui-ux-design'),
(5, 'Finance',                 'finance'),
(6, 'Human Resources',         'human-resources'),
(7, 'Mechanical Engineering',  'mechanical-engineering'),
(8, 'Content Writing',         'content-writing');

-- ---- Users (1 admin + 6 employers + 6 students) ----
INSERT INTO users (id, name, email, password_hash, role, status) VALUES
(1,  'Aarti Sharma',   'admin@jobportal.in',      '$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'admin',    'active'),
(2,  'Rahul Verma',    'rahul.verma@techmint.in', '$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'employer', 'active'),
(3,  'Priya Nair',     'priya.nair@bharatfintech.in','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','employer','active'),
(4,  'Vikram Singh',   'vikram.singh@nimbusdigital.in','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','employer','active'),
(5,  'Sneha Iyer',     'sneha.iyer@kaverimotors.in','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','employer','active'),
(6,  'Sanjay Mehta',   'sanjay.mehta@shreyapharma.in','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','employer','active'),
(7,  'Fatima Khan',    'fatima.khan@vistamedia.in','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','employer', 'active'),
(8,  'Arjun Patel',    'arjun.patel@example.com','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'student',  'active'),
(9,  'Kavya Reddy',    'kavya.reddy@example.com','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'student',  'active'),
(10, 'Rohit Gupta',    'rohit.gupta@example.com', '$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'student',  'active'),
(11, 'Meera Krishnan', 'meera.krishnan@example.com','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i','student', 'active'),
(12, 'Aditya Joshi',   'aditya.joshi@example.com','$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'student',  'blocked'),
(13, 'Neha Chawla',    'neha.chawla@example.com', '$2y$10$YFsh3i5pa2xtxyxxwA6P/.BbEG5ImfCd9hJBziOhTX.zHZP9d5J7i', 'student',  'active');

-- ---- Student profiles (students only) ----
INSERT INTO student_profiles (id, user_id, phone, education, skills, resume_file) VALUES
(1, 8,  '9876543210', 'B.Tech Computer Science, VTU, 2025 - 8.2 CGPA', 'PHP, MySQL, JavaScript, HTML, CSS', NULL),
(2, 9,  '9812345678', 'B.Tech Information Science, JNTUH, 2026 - 8.7 CGPA', 'Python, SQL, Pandas, Data Visualisation', NULL),
(3, 10, '9900112233', 'BCA, Delhi University, 2025 - 74%', 'HTML, CSS, React, Git', NULL),
(4, 11, '9745612380', 'M.Sc Data Science, IIT Madras, 2026', 'R, Statistics, Machine Learning, Python', NULL),
(5, 12, '9822001199', 'B.Tech Mechanical, COEP, 2025', 'AutoCAD, SolidWorks, ANSYS', NULL),
(6, 13, '9798877665', 'B.A. English, Miranda House, 2026', 'Content Writing, SEO, Editing', NULL);

-- ---- Companies (5 approved + 1 pending, pending company = admin test) ----
INSERT INTO companies (id, user_id, company_name, description, location, website, status) VALUES
(1, 2, 'TechMint Solutions',  'Product engineering start-up building SaaS tools for Indian SMBs.', 'Bengaluru', 'https://techmint.example.in', 'approved'),
(2, 3, 'Bharat Fintech Pvt Ltd', 'Digital lending and payments company serving 2M+ customers.', 'Mumbai',   'https://bharatfintech.example.in', 'approved'),
(3, 4, 'Nimbus Digital',      'UX-first digital agency working with global clients.',          'Pune',      'https://nimbusdigital.example.in', 'pending'),
(4, 5, 'Kaveri Motors',       'Two-wheeler manufacturer with plants across South India.',      'Chennai',   'https://kaverimotors.example.in', 'approved'),
(5, 6, 'Shrey Pharma',        'Pharmaceutical company producing affordable generic medicines.', 'Hyderabad', 'https://shreyapharma.example.in', 'approved'),
(6, 7, 'Vista Media',         'Content and performance-marketing agency for D2C brands.',      'New Delhi', 'https://vistamedia.example.in',  'approved');

-- ---- Jobs & Internships (17) ----
-- Deadlines are stored relative to TODAY so the demo never goes stale.
-- job 15 is already EXPIRED, job 16 is CLOSED, jobs 7 & 17 are PENDING approval.
INSERT INTO jobs (id, company_id, category_id, title, description, location, type, salary, deadline, status) VALUES
(1,  1, 1, 'Junior PHP Developer',
 'Build and maintain PHP 8 + MySQL web applications. Work on REST APIs, write unit tests and collaborate with the design team.\n\nRequirements:\n- Strong knowledge of PHP and MySQL\n- Basic understanding of Git\n- Good problem-solving skills',
 'Bengaluru', 'job', '₹4.5 - 6 LPA', DATE_ADD(CURDATE(), INTERVAL 25 DAY), 'open'),

(2,  1, 1, 'Frontend Developer Intern',
 'Create responsive landing pages using HTML, CSS and vanilla JavaScript. You will work closely with senior developers on real client projects.\n\nStipend paid monthly. Certificate and PPO offered to top performers.',
 'Bengaluru', 'internship', '₹15,000 / month', DATE_ADD(CURDATE(), INTERVAL 18 DAY), 'open'),

(3,  1, 2, 'Data Analyst',
 'Turn raw data into actionable insights. Build dashboards, write SQL queries and present findings to product teams.\n\nRequirements:\n- SQL (mandatory)\n- Python or Excel VBA\n- 0-2 years experience',
 'Bengaluru', 'job', '₹6 - 8 LPA', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'open'),

(4,  2, 5, 'Financial Analyst',
 'Prepare MIS reports, variance analysis and forecast models for the lending portfolio. Support month-end closing activities.\n\nRequirements:\n- B.Com / MBA Finance\n- Advanced Excel skills',
 'Mumbai', 'job', '₹7 - 9 LPA', DATE_ADD(CURDATE(), INTERVAL 21 DAY), 'open'),

(5,  2, 1, 'Java Backend Developer',
 'Design scalable microservices in Java (Spring Boot) handling 100k+ daily transactions. Experience with Redis and Kafka is a plus.\n\nRequirements:\n- 2-4 years of Java development\n- REST API design knowledge',
 'Mumbai', 'job', '₹8 - 11 LPA', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'open'),

(6,  2, 3, 'Marketing Intern',
 'Assist the growth team with social media campaigns, email marketing and competitor research. Great first step into fintech marketing.',
 'Mumbai', 'internship', '₹12,000 / month', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'open'),

(7,  3, 4, 'UI/UX Designer',
 'Own the design process from research to high-fidelity prototypes for web and mobile apps. Portfolio with at least 2 case studies required.',
 'Pune', 'job', '₹5 - 7 LPA', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'open'),

(8,  4, 7, 'Graduate Engineer Trainee',
 '12-month GET programme across design, production and quality departments. Rotational training with mentorship from senior engineers.',
 'Chennai', 'job', '₹4.8 LPA', DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'open'),

(9,  4, 7, 'Production Intern',
 'Support shop-floor operations, learn lean manufacturing basics and assist with daily production reports.',
 'Chennai', 'internship', '₹10,000 / month', DATE_ADD(CURDATE(), INTERVAL 16 DAY), 'open'),

(10, 5, 6, 'HR Executive',
 'Handle end-to-end recruitment for pharma roles, coordinate interviews and maintain employee records.\n\nRequirements:\n- MBA HR preferred\n- 0-2 years experience',
 'Hyderabad', 'job', '₹3.6 - 5 LPA', DATE_ADD(CURDATE(), INTERVAL 12 DAY), 'open'),

(11, 5, 8, 'Medical Content Writer',
 'Write accurate, SEO-friendly articles on medicines, diseases and wellness. Must be comfortable reading medical literature.',
 'Hyderabad', 'job', '₹4 - 5.5 LPA', DATE_ADD(CURDATE(), INTERVAL 9 DAY), 'open'),

(12, 6, 3, 'SEO Specialist',
 'Own organic growth for 10+ D2C clients: keyword research, on-page optimisation, link building and monthly reporting.',
 'New Delhi', 'job', '₹4 - 6 LPA', DATE_ADD(CURDATE(), INTERVAL 22 DAY), 'open'),

(13, 6, 8, 'Content Writing Intern',
 'Write blogs, product descriptions and social copy for lifestyle brands. Freshers welcome - training provided.',
 'New Delhi', 'internship', '₹8,000 / month', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'open'),

(14, 1, 2, 'Machine Learning Intern',
 'Work with the data team to build and evaluate recommendation models. Familiarity with scikit-learn and pandas expected.',
 'Bengaluru', 'internship', '₹20,000 / month', DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'open'),

(15, 2, 5, 'Audit Associate',
 'Support internal and statutory audit teams with vouching, reconciliation and compliance documentation.',
 'Mumbai', 'job', '₹5 - 6.5 LPA', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'open'),   -- EXPIRED (deadline passed)

(16, 4, 1, 'Embedded Systems Engineer',
 'Develop firmware for automotive ECUs in C on ARM microcontrollers. Experience with CAN bus is desirable.',
 'Chennai', 'job', '₹6 - 8 LPA', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'closed'),  -- CLOSED listing

(17, 6, 4, 'Graphic Designer',
 'Design social media creatives, banners and brand collateral for D2C clients. Portfolio mandatory.',
 'New Delhi', 'job', '₹3.5 - 5 LPA', DATE_ADD(CURDATE(), INTERVAL 26 DAY), 'pending'); -- awaiting admin approval

-- ---- Applications (10) : covers every status for demo purposes ----
INSERT INTO applications (id, job_id, student_id, status, applied_at) VALUES
(1,  1,  8,  'applied',     DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2,  5,  8,  'shortlisted', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(3,  8,  8,  'applied',     DATE_SUB(NOW(), INTERVAL 1 DAY)),
(4,  1,  9,  'applied',     DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5,  4,  9,  'selected',    DATE_SUB(NOW(), INTERVAL 6 DAY)),
(6,  1,  11, 'applied',     DATE_SUB(NOW(), INTERVAL 5 DAY)),
(7,  2,  10, 'applied',     DATE_SUB(NOW(), INTERVAL 2 DAY)),
(8,  14, 10, 'rejected',    DATE_SUB(NOW(), INTERVAL 7 DAY)),
(9,  12, 11, 'applied',     DATE_SUB(NOW(), INTERVAL 1 DAY)),
(10, 11, 13, 'applied',     DATE_SUB(NOW(), INTERVAL 3 DAY));

-- ---- Saved jobs (bookmarks) - students 8, 9, 10, 13 ----
INSERT INTO saved_jobs (id, student_id, job_id, saved_at) VALUES
(1, 8,  3,  DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 8,  5,  DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 9,  1,  DATE_SUB(NOW(), INTERVAL 3 DAY)),
(4, 10, 6,  DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 13, 12, DATE_SUB(NOW(), INTERVAL 4 HOUR));

-- ---- Notifications (bell) - one demo message for each role ----
INSERT INTO notifications (id, user_id, type, message, link, is_read, created_at) VALUES
(1, 8, 'status',      'Your application for "Java Backend Developer" was shortlisted.', 'student/index.php', 0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 8, 'status',      'Your application for "Junior PHP Developer" is under review.',   'student/index.php', 1, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 2, 'application', 'Kavya Reddy applied to "Junior PHP Developer".',                 'employer/applicants.php?job_id=1', 0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(4, 2, 'application', 'Meera Krishnan applied to "Junior PHP Developer".',              'employer/applicants.php?job_id=1', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 1, 'approval',    'A new company is waiting for your approval.',                    'admin/users.php?role=employer', 0, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(6, 1, 'approval',    'A new listing is waiting for your approval.',                    'admin/listings.php?status=pending', 1, DATE_SUB(NOW(), INTERVAL 2 DAY));
