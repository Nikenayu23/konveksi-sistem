  </main><!-- /main -->

  <!-- Footer -->
  <footer class="bg-white border-t border-gray-200 px-6 py-3 text-center">
    <p class="text-xs text-gray-400">
      &copy; <?= date('Y') ?> <?= TOKO_NAMA ?> .  v<?= APP_VERSION ?> 
    </p>
  </footer>

</div><!-- /lg:ml-64 -->

<script>
// Toggle Sidebar Mobile
function toggleSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const overlay = document.getElementById('overlay');
  sidebar.classList.toggle('open');
  overlay.classList.toggle('hidden');
}

// Auto-dismiss flash setelah 4 detik
setTimeout(() => {
  const flash = document.getElementById('flash-msg');
  if (flash) flash.style.transition = 'opacity 0.5s', flash.style.opacity = '0',
    setTimeout(() => flash.remove(), 500);
}, 4000);
</script>
<?= $extraScript ?? '' ?>
</body>
</html>
