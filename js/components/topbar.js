/**
 * Topbar Component
 * Top header bar with user profile
 */
Now.getManager('component').define('topbar', {
  template:
    `<header class="topbar">
      <div data-component="api" data-endpoint="api/index/auth/me" data-refresh-event="form:submitted,table:action,auth:restored">
        <div class="topbar-left">
          <h1 data-text="data.web_title">Nowjs</h1>
          <p data-text="data.web_description">Admin Framework</p>
        </div>
        <div class="topbar-right">
          <!-- User profile dropdown -->
          <button class="user-profile btn dropdown">
            <img data-attr="src:data.avatar" class="avatar">
            <span class="user-name" data-text="data.name"></span>
            <ul>
              <li data-show="data.id > 0"><a data-attr="href:'profile?id=' + data.id" class="icon-customer" data-i18n>Edit Profile</a></li>
              <!-- เลือกภาษาและสลับธีมอยู่ในเมนูนี้ เพื่อประหยัดพื้นที่แถบบน (css/styles.css .topbar-lang)
                   lang-toggle: คลิกที่แถวสลับภาษาวน คลิก TH/EN เลือกตรง · data-lang-label ต้องมี ไม่งั้นมันเขียนทับ span แรก -->
              <li class="topbar-lang" data-component="lang-toggle" data-locales="th,en" title="{LNG_Switch language}">
                <span class="icon-language" data-i18n>Language</span>
                <span data-lang-label hidden></span>
                <ul class="lang-options">
                  <li><a data-locale="th">TH</a></li>
                  <li><a data-locale="en">EN</a></li>
                </ul>
              </li>
              <li><a data-component="config"><span data-i18n>Toggle theme</span></a></li>
              <li data-show="data.id > 0"><a href="logout" class="icon-signout" data-i18n>Logout</a></li>
              <li data-show="data.id == 0"><a href="login" class="icon-signin" data-i18n>Login</a></li>
            </ul>
          </button>

          <!-- Menu toggle component (toggles side menu) -->
          <button class="menu-toggle sidemenu-toggle">
            <span class="toggle-icon">
              <span class="toggle-bar"></span>
              <span class="toggle-bar"></span>
              <span class="toggle-bar"></span>
            </span>
          </button>
        </div>
      </div>
    </header>`
});
