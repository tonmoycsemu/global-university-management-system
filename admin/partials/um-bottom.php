          </div><!-- /.um -->
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="js/jquery.cookie.js" type="text/javascript"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/bootstrap.bundle.min.js"></script>
  <script>
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();
        var menu = document.querySelector(this.getAttribute("href"));
        if (!menu) return;
        var open = menu.classList.contains("show");
        document.querySelectorAll('#sidebar .submenu.show').forEach(function (m) { if (m !== menu) m.classList.remove("show"); });
        menu.classList.toggle("show", !open);
        this.setAttribute("aria-expanded", open ? "false" : "true");
      });
    });
  });
  </script>
</body>
</html>
