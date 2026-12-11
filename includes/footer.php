    </div><!-- /.container -->
</main>

<!-- ============ Footer ============ -->
<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <h3 class="logo"><span class="logo-icon">J</span> JobPortal</h3>
            <p class="muted">Find the job or internship that fits your future.</p>
        </div>
        <div>
            <h4>For Students</h4>
            <ul class="footer-links">
                <li><a href="<?= e(url('index.php')) ?>#latest">Latest Jobs</a></li>
                <li><a href="<?= e(url('index.php')) ?>#categories">Categories</a></li>
            </ul>
        </div>
        <div>
            <h4>For Employers</h4>
            <ul class="footer-links">
                <li><a href="<?= e(url('index.php')) ?>#latest">Live Listings</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container">
            &copy; <?= date('Y') ?> JobPortal &mdash; Built with PHP, MySQL &amp; vanilla JS.
        </div>
    </div>
</footer>

<!-- Cache busting: forces the browser to pick up JS changes immediately -->
<script src="<?= e(url('assets/js/main.js')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/main.js') ?>"></script>
</body>
</html>
