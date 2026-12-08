<!-- Page Body Start-->
        <div class="page-body-wrapper horizontal-menu">
            <!-- Page Sidebar Start-->
            <header class="main-nav">
                <div class="sidebar-user text-center"><a class="setting-primary" href="javascript:void(0)"><i
                            data-feather="settings"></i></a><img class="img-90 rounded-circle"
                        src="assets/images/dashboard/1.png" alt=""><a
                        href="user-profile.html">
                        <h6 class="mt-3 f-14 f-w-600">AAIS Personnel</h6>
                    </a>
<!--                     <p class="mb-0 font-roboto">Human Resources Department</p> -->                </div>
                <nav>
                    <div class="main-navbar">
                        <div class="left-arrow" id="left-arrow"><i data-feather="arrow-left"></i></div>
                        <div id="mainnav">
                            <ul class="nav-menu custom-scrollbar">
                                <li class="back-btn">
                                    <div class="mobile-back text-end"><span>Back</span><i class="fa fa-angle-right ps-2"
                                            aria-hidden="true"></i></div>
                                </li>
                                <li class="sidebar-main-title">
                                    <div>
                                        <h6>General </h6>
                                    </div>
                                </li>
                                <?php if ((int) session('level') === 99): ?>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('school')?>"><i
                                            data-feather="settings"></i><span>School Setup</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('term')?>"><i
                                            data-feather="calendar"></i><span>Academic Calendar</span></a></li>
                                <?php endif; ?>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('lesson')?>"><i
                                            data-feather="grid"></i><span>Lesson Plan</span></a></li>
                                <li class="sidebar-main-title">
                                    <div>
                                        <h6>Examination </h6>
                                    </div>
                                </li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('students')?>"><i
                                            data-feather="users"></i><span>Students</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('indivstudent')?>"><i
                                            data-feather="user"></i><span>Termly Student Update</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('broadsheet')?>"><i
                                            data-feather="grid"></i><span>Score-Sheet</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('comments')?>"><i
                                            data-feather="edit-3"></i><span>Comment Studio</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('reportsheet')?>"><i
                                            data-feather="grid"></i><span>Report-Sheet</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('creportsheet')?>"><i
                                            data-feather="grid"></i><span>Cummulative Report-Sheet</span></a></li>
                                <?php if ((int) session('level') === 99): ?>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('import')?>"><i
                                            data-feather="upload-cloud"></i><span>AI Data Import</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('export')?>"><i
                                            data-feather="download"></i><span>Data Export</span></a></li>
                                <li class="dropdown"><a class="nav-link menu-title link-nav" href="<?=base_url('settings')?>"><i
                                            data-feather="cpu"></i><span>AI Settings</span></a></li>
                                <?php endif; ?>
                            </ul>
                        </div>
                        <div class="right-arrow" id="right-arrow"><i data-feather="arrow-right"></i></div>
                    </div>
                </nav>
            </header>
            <!-- Page Sidebar Ends-->