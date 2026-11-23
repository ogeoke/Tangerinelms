var UserManagement = {
    oLangs: new LanguageManager(),

    selectedOrgBranch: 0,
    showDescendants: false,
    showSuspended: true,
    filterText: "",
    userFilter: "",
    useAdvancedFilter: false,

    dynSelection: {},
    fieldList: [],
    numVarFields: 0,

    baseUrl: "",
    templatePath: "",
    perms: {},
    specialUsersList: [],

    init: function (o) {
        if (o.langs) this.oLangs.set(o.langs);
        if (o.baseUrl) this.baseUrl = o.baseUrl;
        if (o.selectedOrgBranch) this.selectedOrgBranch = o.selectedOrgBranch;
        if (o.showDescendants) this.showDescendants = o.showDescendants;
        if (o.showSuspended) this.showSuspended = o.showSuspended;
        if (o.filterText) this.filterText = o.filterText;
        if (o.userFilter) this.userFilter = o.userFilter;
        if (o.useAdvancedFilter) this.useAdvancedFilter = o.useAdvancedFilter;
        if (o.dynSelection) this.dynSelection = o.dynSelection;
        if (o.numVarFields) this.numVarFields = o.numVarFields;
        if (o.templatePath) this.templatePath = o.templatePath;
        if (o.perms) this.perms = o.perms;
        if (o.specialUsersList) this.specialUsersList = o.specialUsersList;
        if (o.fieldList) this.fieldList = o.fieldList;

        YAHOO.util.Event.onDOMReady(function () {

            var D = YAHOO.util.Dom,
                E = YAHOO.util.Event,
                U = UserManagement,
                L = U.oLangs;

            //filter behaviour events
            E.addListener('filter_text', "keypress", function (e) {
                if (E.getCharCode(e) === 13) {
                        E.preventDefault(e);
                        U.filterText = this.value;
                        DataTable_usertable.refresh();
                }
            });

            E.addListener("filter_set", "click", function (e) {
                E.preventDefault(e);
                U.filterText = D.get("filter_text").value;
                DataTable_usertable.refresh();
            });

            E.addListener("filter_reset", "click", function (e) {
                E.preventDefault(e);
                D.get("filter_text").value = "";
                U.filterText = "";
                DataTable_usertable.refresh();
            });

            E.addListener("flatview", "click", function () {
                U.showDescendants = this.checked;
                DataTable_usertable.refresh();
            });

            E.addListener("show_suspended", "click", function () {
                U.showSuspended = this.checked;
                DataTable_usertable.refresh();
            });

            // === Create User Callback ===
            var createUserCallback = function (o) {
                U.showAlert(o.message || "", o.success);
                if (o.success) {
                    // the dialog keeps an earlier refusal under its title: clear it, the new user was created
                    var dialogMessage = D.get("usertable_createDialog_dialog_message");
                    if (dialogMessage) dialogMessage.innerHTML = "";
                }

                if (o.force_page_refresh) {
                    window.location.reload();
                }

                ["username", "firstname", "lastname", "email", "password", "password_confirm"].forEach(function (id) {
                    var el = D.get(id);
                    if (el) el.value = "";
                });

                D.get("username").focus();
                DataTable_usertable.refresh();
            };

            // === Create User Dialog setup ===
            var create_links = D.getElementsByClassName('ico-wt-sprite subs_add', 'a', 'usertable_table_container');
            var faCreateLinks = document.querySelectorAll('a:has([data-lucide="user-plus"])');

            function getCreateDialogConfig() {
                return {
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: false,
                    constraintoviewport: false,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: true,
                    ajaxUrl: "ajax.adm_server.php?r=" + U.baseUrl + "/create",
                    renderEvent: function () {
                        E.onAvailable("create_user_tabview", function () {
                            new YAHOO.widget.TabView("create_user_tabview");
                        });

                        E.onAvailable("createuser_orgchart_tree", function () {
                            var sel = U.selectedOrgBranch;
                            YAHOO.runtimeWidgets["createuser_orgchart_tree"]({
                                initialSelectedNode: sel,
                                initialSelectorData: [sel]
                            });
                        });

                        E.onAvailable("create_user_main_container", function () {
                            var form = D.get("create_user_main_container").querySelector("form");
                            if (form) form.setAttribute("autocomplete", "off");
                            var inputs = D.get("create_user_main_container").querySelectorAll("input");
                            inputs.forEach(function (input) {
                                input.setAttribute("autocomplete", input.type === "password" ? "new-password" : "off");
                            });
                        });

                        E.onAvailable("username", function () {
                            D.get("username").focus();
                        });
                    },

                    beforeSubmitEvent: function () {
                        var valid = true;
                        var allInputs = document.querySelectorAll("#create_user_main_container input");
                        allInputs.forEach(function (input) { input.style.border = ""; });

                        var requiredFields = ["username", "firstname", "lastname", "email"];
                        var passwordField = D.get("password") || D.get("new_password");
                        var confirmField = D.get("password_confirm") || D.get("new_password_confirm");

                        if (passwordField && confirmField) {
                            requiredFields.push(passwordField.id, confirmField.id);
                        }

                        requiredFields.forEach(function (id) {
                            var el = D.get(id);
                            if (el && el.value.trim() === "") {
                                let msg;
                                if (id === "username") msg = "Username cannot be blank.";
                                else if (id === passwordField?.id) msg = "Please type in a password.";
                                else if (id === confirmField?.id) msg = "Please confirm your password.";
                                else msg = "Please fill all required fields.";

                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                el.style.border = "1px solid red";
                                valid = false;

                                getDialog("usertable_createDialog").unsetLoadingMsg();
                                throw new Error("Form Validation Failed");
                            }
                        });

                        // Username validation
                        var usernameField = D.get("username");
                        if (usernameField && usernameField.value.trim() !== "") {
                            var username = usernameField.value.trim();
                            var usernamePattern = /^[a-zA-Z0-9._-]+$/;
                            if (!usernamePattern.test(username)) {
                                var msg = "Username is invalid. Only letters, numbers, dots, underscores, and hyphens are allowed.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                usernameField.style.border = "1px solid red";
                                valid = false;
                            } else if (username.length < 3 || username.length > 30) {
                                var msg = "Username must be between 3 and 30 characters long.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                usernameField.style.border = "1px solid red";
                                valid = false;
                            }
                        }

                        // First Name and Last name validation
                        var firstnameField = D.get("firstname");
                        if (firstnameField && firstnameField.value.trim() !== "") {
                            var firstname = firstnameField.value.trim();
                            var namePattern = /^[a-zA-ZÀ-ž\s'-]+$/; // allows accented chars and apostrophes
                            if (!namePattern.test(firstname)) {
                                var msg = "First name is invalid. Only Letters, spaces, apostrophes, and hyphens are allowed.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                firstnameField.style.border = "1px solid red";
                                valid = false;
                            } else if (firstname.length < 3) {
                                var msg = "First name must be at least 3 characters long.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                firstnameField.style.border = "1px solid red";
                                valid = false;
                            } else if (firstname.length > 30) {
                                var msg = "First name must be no more than 30 characters long.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                firstnameField.style.border = "1px solid red";
                                valid = false;
                            }
                        }

                        var lastnameField = D.get("lastname");
                        if (lastnameField && lastnameField.value.trim() !== "") {
                            var lastname = lastnameField.value.trim();
                            var namePattern = /^[a-zA-ZÀ-ž\s'-]+$/; // same pattern as above
                            if (!namePattern.test(lastname)) {
                                var msg = "Last name is invalid. Only letters, spaces, apostrophes, and hyphens are allowed.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                lastnameField.style.border = "1px solid red";
                                valid = false;
                            } else if (lastname.length < 3) {
                                var msg = "Last name must be at least 3 characters long.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                lastnameField.style.border = "1px solid red";
                                valid = false;
                            } else if (lastname.length > 30) {
                                var msg = "Last name must be no more than 30 characters long.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                lastnameField.style.border = "1px solid red";
                                valid = false;
                            }
                        }

                        // Email validation
                        var emailField = D.get("email");
                        if (emailField) {
                            var email = emailField.value.trim();
                            var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                            if (email && !emailPattern.test(email)) {
                                var msg = "Please enter a valid email address.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                emailField.style.border = "1px solid red";
                                valid = false;
                            }
                        }

                        // Password confirmation
                        if (passwordField && confirmField) {
                            if (passwordField.value.trim() !== confirmField.value.trim()) {
                                var msg = "Passwords do not match.";
                                LMSNotification.error(msg);
                                U.showAlert(msg, false);
                                passwordField.style.border = confirmField.style.border = "1px solid red";
                                valid = false;
                            }
                        }

                        if (!valid) {
                            getDialog("usertable_createDialog").unsetLoadingMsg();
                            throw new Error("Form Validation Failed");
                        }

                        return valid;
                    },

                    destroyEvent: function () {
                        if (typeof TreeView_createuser_orgchart_tree !== "undefined" && TreeView_createuser_orgchart_tree) {
                            TreeView_createuser_orgchart_tree.destroy();
                            TreeView_createuser_orgchart_tree = null;
                        }
                    },
                    callback: createUserCallback,
                    upload: createUserCallback
                };
            }

            E.addListener(faCreateLinks, "click", CreateDialog("usertable_createDialog", getCreateDialogConfig()));
            E.addListener(create_links, "click", CreateDialog("usertable_createDialog", getCreateDialogConfig()));




            function loadListenerEditPwd() {
                E.onAvailable("multimod_sel_password", function () {
                    E.addListener(this, "change", function () {
                        if (this.checked == true) {
                            // var el = D.get("multimod_sel_send_alert");
                            // if (el) el.checked = true;
                            var m = D.get("multimod_sel_send_alert");
                            if (m) m.disabled = false;
                        } else {
                            var el = D.get("multimod_sel_send_alert");
                            if (el) el.checked = false;
                            var m = D.get("multimod_sel_send_alert");
                            if (m) m.disabled = true;
                        }
                    });
                });

                E.onAvailable("multimod_sel_link_reset_password", function () {
                    E.addListener(this, "change", function () {
                        if (this.checked == true) {
                            var m = D.get("multimod_sel_password");
                            if (m) m.disabled = true;
                            var m = D.get("multimod_sel_send_alert");
                            if (m) m.disabled = true;
                            var m = D.get("multimod_sel_force_change");
                            if (m) m.disabled = true;
                            var el = D.get("multimod_sel_password");
                            if (el) el.checked = false;
                            var el = D.get("multimod_sel_send_alert");
                            if (el) el.checked = false;
                            var el = D.get("multimod_sel_force_change");
                            if (el) el.checked = false;
                        } else {
                            var m = D.get("multimod_sel_password");
                            if (m) m.disabled = false;
                            // var m = D.get("multimod_sel_send_alert");
                            // if (m) m.disabled = false;
                            var m = D.get("multimod_sel_force_change");
                            if (m) m.disabled = false;
                            var el = D.get("multimod_sel_password");
                            if (el) el.checked = false;
                            var el = D.get("multimod_sel_send_alert");
                            if (el) el.checked = false;
                            var el = D.get("multimod_sel_force_change");
                            if (el) el.checked = false;
                        }
                    });
                });

                E.onAvailable("multimod_sel_force_change", function () {
                    E.addListener(this, "change", function () {
                        if (this.checked == true) {
                            // var el = D.get("multimod_sel_send_alert");
                            // if (el) el.checked = false;
                            var m = D.get("multimod_sel_link_reset_password");
                            if (m) m.disabled = true;
                        } else {
                            // var el = D.get("multimod_sel_link_reset_password");
                            // if (el) el.checked = true;
                            var m = D.get("multimod_sel_link_reset_password");
                            if (m) m.disabled = false;
                        }
                    });
                });
            }

            //multi delete confirm dialog
            var multiDeleteEvent = function (s, e, u) {
                var body, count_sel = DataTableSelector_usertable.num_selected;
                if (count_sel > 0) {
                    body = '<form method="POST" id="usertable_multidel_dialog_form" action="' + u + '">'
                        + '<p>' + L.get('_DEL') + ': ' + count_sel + ' ' + L.get('_USERS') + '</p>'
                        + '<input type="hidden" name="users" value="' + DataTableSelector_usertable.toString() + '" />'
                        + '</form>';
                } else {
                    body = '<p>' + L.get('_EMPTY_SELECTION') + '</p>';
                }
                var oDialog = CreateDialog("usertable_multiDeleteDialog", {
                    width: "500px",
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: true,
                    constraintoviewport: true,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: false,
                    confirmOnly: (count_sel > 0 ? false : true),
                    header: L.get('_AREYOUSURE'),
                    body: body,
                    callback: function (o) {
                        if (o.list) {
                            var i;
                            for (i = 0; i < o.list.length; i++)
                                DataTableSelector_usertable.remsel(o.list[i]);
                        }
                        this.destroy();
                        U.updateDeletedUsersTotal(o);
                        DataTable_usertable.refresh();
                    }
                });
                oDialog.call(this, e);
            };

            //multi genpwd confirm dialog
            var multiGenPwdEvent = function (s, e, u) {
                var body, count_sel = DataTableSelector_usertable.num_selected;
                if (count_sel > 0) {
                    body = '<form method="POST" id="usertable_multigenpwd_dialog_form" action="' + u + '">'
                        + '<p>' + L.get('_MOD') + ': ' + count_sel + ' ' + L.get('_USERS') + '</p>'
                        + '<input type="hidden" name="users" value="' + DataTableSelector_usertable.toString() + '" />'
                        + '</form>';
                } else {
                    body = '<p>' + L.get('_EMPTY_SELECTION') + '</p>';
                }
                var oDialog = CreateDialog("usertable_multiGenPwdDialog", {
                    width: "500px",
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: true,
                    constraintoviewport: true,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: false,
                    confirmOnly: (count_sel > 0 ? false : true),
                    header: L.get('_AREYOUSURE'),
                    body: body,
                    callback: function (o) {
                        if (o.list) {
                            var i;
                            for (i = 0; i < o.list.length; i++)
                                DataTableSelector_usertable.remsel(o.list[i]);
                        }
                        this.destroy();
                        U.updateDeletedUsersTotal(o);
                        DataTable_usertable.refresh();
                    }
                });
                oDialog.call(this, e);
            };

            //multi unassoc/assoc
            var multiUnassocEvent = function (s, e, u) {
                var body, count_sel = DataTableSelector_usertable.num_selected;
                if (count_sel > 0) {
                    var idOrg = U.selectedOrgBranch;
                    var node = TreeView_usertree._getNodeById(idOrg);
                    body = '<form method="POST" id="usertable_multiunassoc_dialog_form" action="' + u + '">'
                        + '<p>' + L.get('_REMOVE_FROM_NODE') + ': ' + count_sel + ' ' + L.get('_USERS') + '</p>'
                        + '<p>' + L.get('_DIRECTORY_MEMBERTYPETREE') + ': ' + (node ? node.getLabel() : '') + '</p>'
                        + '<input type="hidden" name="users" value="' + DataTableSelector_usertable.toString() + '" />'
                        + '<input type="hidden" name="id_org" value="' + idOrg + '" />'
                        + '</form>';
                } else {
                    body = '<p>' + L.get('_EMPTY_SELECTION') + '</p>';
                }
                var oDialog = CreateDialog("usertable_multiUnassocDialog", {
                    width: "500px",
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: true,
                    constraintoviewport: true,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: false,
                    confirmOnly: (count_sel > 0 ? false : true),
                    header: L.get('_AREYOUSURE'),
                    body: body,
                    callback: function (o) {
                        if (o.list) {
                            var i;
                            for (i = 0; i < o.list.length; i++)
                                DataTableSelector_usertable.remsel(o.list[i]);
                        }
                        this.destroy();
                        DataTable_usertable.refresh();
                    }
                });
                oDialog.call(this, e);
            };

            //multi suspend
            var multiSuspendEvent = function (s, e, u) {
                var body, count_sel = DataTableSelector_usertable.num_selected;
                if (count_sel > 0) {
                    var action = L.get(u.match('action=0') ? '_SUSPEND' : '_REACTIVATE');
                    body = '<form method="POST" id="usertable_multisuspend_dialog_form" action="' + u + '">'
                        + '<p>' + action + ': ' + count_sel + ' ' + L.get('_USERS') + '</p>'
                        + '<input type="hidden" name="users" value="' + DataTableSelector_usertable.toString() + '" />'
                        + '</form>';
                } else {
                    body = '<p>' + L.get('_EMPTY_SELECTION') + '</p>';
                }
                var oDialog = CreateDialog("usertable_multiSuspendDialog", {
                    width: "500px",
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: true,
                    constraintoviewport: true,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: false,
                    confirmOnly: (count_sel > 0 ? false : true),
                    header: L.get('_AREYOUSURE'),
                    body: body,
                    callback: function () {
                        this.destroy();
                        DataTable_usertable.refresh();
                    }
                });
                oDialog.call(this, e);
            };

            //multi mod
            var multiModifyEvent = function (s, e, u) {
                var body, oDs = DataTableSelector_usertable;
                var count_sel = oDs.num_selected;
                var oConfig = {
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: false,
                    constraintoviewport: false,
                    draggable: true,
                    hideaftersubmit: false
                };
                if (count_sel > 0) {
                    oConfig.isDynamic = true;
                    oConfig.ajaxUrl = "ajax.adm_server.php?r=" + U.baseUrl + "/multimod&users_count=" + count_sel + (u && u.indexOf("reset_pwd=1") !== -1 ? "&reset_pwd=1" : "");
                    oConfig.confirmOnly = false;
                    oConfig.renderEvent = function () {
                        loadListenerEditPwd()
                        E.onAvailable("multimod_users", function () {
                            var el = D.get("multimod_users");
                            if (el) el.value = oDs.toString();
                        });
                        E.onAvailable("usertable_multimodDialog", function () {
                            var form = D.get("usertable_multimodDialog").querySelector("form");
                            if (form) form.setAttribute("autocomplete", "off");
                            var inputs = D.get("usertable_multimodDialog").querySelectorAll("input");
                            inputs.forEach(function (input) {
                                input.setAttribute("autocomplete", input.type === "password" ? "new-password" : "off");
                            });
                        });
                    };
                    oConfig.callback = function (o) {
                        this.destroy();
                        DataTable_usertable.refresh();
                    };
                } else {
                    oConfig.width = "500px";
                    oConfig.isDynamic = false,
                        oConfig.header = L.get('_MOD');
                    oConfig.body = '<p>' + L.get('_EMPTY_SELECTION') + '</p>';
                    oConfig.confirmOnly = true;
                }
                CreateDialog("usertable_multimodDialog", oConfig).call(this, e);
            };


            var csvExportEvent = function () {
                var f = D.get("csv_form");
                var i = D.get("csv_input");
                i.value = DataTableSelector_usertable.toString();
                f.submit();
            };

			E.addListener("apply_dyn_filter", "click", function(e) { DataTable_usertable.refresh(); });
			E.addListener("reset_dyn_filter", "click", function(e) { YAHOO.dynFilter.resetFilter(); DataTable_usertable.refresh(); });

            var renderDropdown = function (items, prefixId) {
                return `
					  <div class="dropdown d-inline-block">
						<button class="btn btn-rounded btn-xs forma-button forma-button-v1 dropdown-toggle px-2" 
							id="${prefixId}-moreActionsDropdown" type="button" data-bs-toggle="dropdown" 
							style="border: solid 1px var(--color-primary);">More Actions</button>
						<div class="dropdown-menu" aria-labelledby="moreActionsDropdown">
						<h6 class="dropdown-header">More Actions</h6>
						  ${items.map(item => `
							  <a id="${prefixId}-${item.id}" class="dropdown-item" href="#">
								${item.text}
							  </a>`).join('')}
						</div>
					  </div>`;
            };

            var renderAndInitDropdown = function (id, prefixId) {
                document.getElementById(id).innerHTML = renderDropdown(items, prefixId);
                items.forEach(function (item) {
                    E.addListener(prefixId + '-' + item.id, "click", item.handler);
                });
            }

            // Build item list
            var items = [];

            items.push({
                id: "export_csv",
                text: L.get('_EXPORT_CSV'),
                handler: function (e) {
                    e.preventDefault();
                    csvExportEvent();
                }
            });

            if (U.perms.associate_user) {
                items.push({
                    id: "remove_node",
                    text: L.get('_REMOVE_FROM_NODE'),
                    handler: function (e) {
                        e.preventDefault();
                        multiUnassocEvent(null, e, "ajax.adm_server.php?r=" + U.baseUrl + "/multiunassoc");
                    }
                });
            }

            if (U.perms.mod_user) {
                items.push({
                    id: "suspend",
                    text: L.get('_SUSPEND'),
                    handler: function (e) {
                        e.preventDefault();
                        multiSuspendEvent(null, e, "ajax.adm_server.php?r=" + U.baseUrl + "/multisuspend&action=0");
                    }
                });

                items.push({
                    id: "reactivate",
                    text: L.get('_REACTIVATE'),
                    handler: function (e) {
                        e.preventDefault();
                        multiSuspendEvent(null, e, "ajax.adm_server.php?r=" + U.baseUrl + "/multisuspend&action=1");
                    }
                });

                if (U.perms.reset_pwd) { // off on 1Gov: passwords live in 1Gov SSO
                    items.push({
                        id: "reset_pass",
                        text: L.get('_RESET_PASSWORD'),
                        handler: function (e) {
                            e.preventDefault();
                            multiModifyEvent(null, e, "ajax.adm_server.php?r=" + U.baseUrl + "/modmultiuser&reset_pwd=1");
                        }
                    });
                }
            }

            if (U.perms.del_user) {
                items.push({
                    id: "delete",
                    text: L.get('_DEL'),
                    handler: function (e) {
                        e.preventDefault();
                        multiDeleteEvent(null, e, "ajax.adm_server.php?r=" + U.baseUrl + "/delmultiuser");
                    }
                });
            }

            renderAndInitDropdown("moreActionsContainerTop", "top");
            renderAndInitDropdown("moreActionsContainerBottom", "bottom");


        }); //end onDOMready
    },

    showAlert: function (message, success=false) {
        var msgDiv = document.getElementById("msgDiv");
        var msgSpan = msgDiv ? msgDiv.querySelector('span') : null;

        if (msgDiv && msgSpan) {
            msgDiv.classList.remove("alert-danger", "alert-success", "text-primary");
            msgDiv.classList.add(success ? "alert-success" : "alert-danger");
            if (success) msgDiv.classList.add("text-primary");

            msgSpan.textContent = message;
            msgDiv.classList.remove("hidden");
            msgDiv.classList.add("show");
        }
    },

    orgbranchFormatter: function (elLiner, oRecord, oColumn, oData) {
        var output = "";
        if (!UserManagement.specialUsersList.includes(oRecord.getData("userid"))) {
            if (oData > 0 && UserManagement.selectedOrgBranch > 0) {
                output += '<a id="user_unassoc_' + oRecord.getData("id") + '" '
                    + ' title="' + UserManagement.oLangs.get('_REMOVE_FROM_NODE') + '" '
                    + ' href="ajax.adm_server.php?r=' + UserManagement.baseUrl + '/unassoc&id_user=' + oRecord.getData("id") + '&id_org=' + UserManagement.selectedOrgBranch + '">'
                    + '<i data-lucide="user-x"></i>'
                    + '</a>';
            } else {
                output += '&nbsp;';
            }
        } else {
            output += '&nbsp;';
        }

        elLiner.innerHTML = output;
    },

    labelFormatter: function (elLiner, oRecord, oColumn, oData) {
        elLiner.innerHTML = '<label for="usertable_sel_' + oRecord.getData("id") + '">' + oData + '</label>';
    },


    suspendFormatter: function (elLiner, oRecord, oColumn, oData) {
        if (!UserManagement.specialUsersList.includes(oRecord.getData("userid")) && !oRecord.getData("suspend_locked")) {
            var isSuspended = oData > 0;
            var iconName = isSuspended ? 'user-round-x' : 'user-check';
            var tooltip = UserManagement.oLangs.get(isSuspended ? '_SUSPEND' : '_REACTIVATE');
            elLiner.innerHTML = '<a id="user_suspend_' + oRecord.getData("id") + '" '
                + ' title="' + tooltip + '" '
                + ' href="ajax.adm_server.php?r=' + UserManagement.baseUrl + '/suspend&id=' + oRecord.getData("id") + '&action=' + (oData > 0 ? 0 : 1) + '">'
                + '<i data-lucide="' + iconName + '"></i></a>';
        } else {
            elLiner.innerHTML = '&nbsp;';
        }
    },

    usermodFormatter: function (elLiner, oRecord, oColumn, oData) {
        var translation = YAHOO.DataTableLangManager
            ? YAHOO.DataTableLangManager.get("_EDIT")
            : "Edit";
        if (!UserManagement.specialUsersList.includes(oRecord.getData("userid"))) {
            elLiner.innerHTML =
                '<a id="user_mod_' +
                oRecord.getData("id") +
                '" ' +
                ' title="' +
                translation +
                '" ' +
                ' href="' +
                oData +
                '">' +
                '<i data-lucide="pencil"></i></a>';
        }
    },

    profileFormatter: function (elLiner, oRecord, oColumn, oData) {
        if (!UserManagement.specialUsersList.includes(oRecord.getData("userid"))) {
            elLiner.innerHTML = '<a id="user_profile_' + oRecord.getData("id") + '" '
                + ' title="' + UserManagement.oLangs.get('_DETAILS') + '" '
                + ' href="ajax.adm_server.php?r=' + UserManagement.baseUrl + '/profile_dialog&id=' + oRecord.getData("id") + '">'
                + '<i data-lucide="search"></i></a>';
        } else {
            elLiner.innerHTML = '&nbsp;';
        }

    },

    requestBuilder: function (oState, oSelf) {
        var sort, dir, startIndex, results;

        oState = oState || {pagination: null, sortedBy: null};

        startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
        results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
        sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
        dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";

        var i, output = "&results=" + results
            + "&startIndex=" + startIndex
            + "&sort=" + sort
            + "&dir=" + dir
            + UserManagement.selectAllAdditionalFilter();

        for (i = 0; i < UserManagement.numVarFields; i++) {
            output += "&_dyn_field[" + i + "]=" + YAHOO.util.Dom.get("_dyn_field_selector_" + i).value
        }
        output += "&view=" + encodeURIComponent(UserManagement.userFilter);
        return output;
    },

    setDropDownRefreshEvent: function () {
        YAHOO.util.Event.addListener(this, "change", function () {
            UserManagement.dynSelection[this.id] = this.selectedIndex;
            DataTable_usertable.refresh();
        });
    },

    setSortButtonRefreshEvent: function () {
        var oDt = DataTable_usertable;
        YAHOO.util.Event.addListener(this, "click", function (e) {
            YAHOO.util.Event.preventDefault(e);

            var oColumn = oDt.getColumn(this);

            //load adjusted <select> into column label
            var index = this.id.replace('_dyn_field_sort_', '');
            var selected = YAHOO.util.Dom.get('_dyn_field_selector_' + index).value;
            oColumn.label = UserManagement.getDynLabelMarkup(index, selected);

            var oSortedBy = oDt.get("sortedBy"), sDir = oDt.CLASS_ASC;
            if (oSortedBy.key == oColumn.getKey()) {
                sDir = (oSortedBy.dir == oDt.CLASS_ASC ? oDt.CLASS_DESC : oDt.CLASS_ASC);
            }
            oDt.sortColumn(oColumn, sDir);
        });

    },

    updateDeletedUsersTotal: function (o) {
        var num = o.total_deleted_users;
        if (num !== null && num !== false) {
            var el = YAHOO.util.Dom.get("show_deleted_users");
            if (el) {
                var str = el.firstChild.innerHTML;
                el.firstChild.innerHTML = str.replace(/^(.*[\(])(\d)([\)].*$)/i, "$1" + num + "$3");
            }
        }
    },

    getDynLabelMarkup: function (index, selected) {
        var x, id = '_dyn_field_selector_' + index, sort_str = UserManagement.oLangs.get('_SORT');
        var output = '<select id="' + id + '" name="_dyn_field_selector[' + index + ']">';

        for (x in UserManagement.fieldList) {
            output += '<option value="' + x + '"'
                + (selected == x ? ' selected="selected"' : '')
                + '>' + UserManagement.fieldList[x] + '</option>';
        }
        output += '</select>';

        output += '<a id="_dyn_field_sort_' + index + '" href="javascript:;">';
        output += '<img src="' + UserManagement.templatePath + 'images/standard/sort.png" ';
        output += 'title="' + sort_str + '" alt="' + sort_str + '" />';
        output += '</a>';

        UserManagement.dynSelection[id] = selected;
        return output;
    },

    selectAllAdditionalFilter: function () {
        return "&id_org=" + UserManagement.selectedOrgBranch +
            "&descendants=" + (UserManagement.showDescendants ? '1' : '0') +
            "&filter_text=" + (UserManagement.useAdvancedFilter ? "" : UserManagement.filterText) +
            "&suspended=" + (UserManagement.showSuspended ? '1' : '0') +
            "&dyn_filter=" + (UserManagement.useAdvancedFilter ? encodeURI(YAHOO.dynFilter.toString()) : "");
    },

    beforeRenderEvent: function () {
        var slist = YAHOO.util.Selector.query('select[id^=_dyn_field_selector_]');
        var blist = YAHOO.util.Selector.query('a[id^=_dyn_field_sort_]');
        var i;

        for (i = 0; i < slist.length; i++) {
            slist[i].disabled = true;
            YAHOO.util.Event.purgeElement(slist[i]);
        }
        for (i = 0; i < blist.length; i++) {
            YAHOO.util.Event.purgeElement(blist[i]);
        }

        var elList = YAHOO.util.Selector.query('a[id^=user_suspend_]');
        YAHOO.util.Event.purgeElement(elList);

        elList = YAHOO.util.Selector.query('a[id^=user_mod_]');
        YAHOO.util.Event.purgeElement(elList);

        elList = YAHOO.util.Selector.query('a[id^=user_unassoc_]');
        YAHOO.util.Event.purgeElement(elList);

        elList = YAHOO.util.Selector.query('a[id^=user_profile_]');
        YAHOO.util.Event.purgeElement(elList);
    },

    // Marks suspended rows (theme.css writes them in red) and labels every cell with its
    // column header, which the phone layout shows as label/value pairs (td[data-label]).
    decorateRows: function () {
        var table = YAHOO.util.Dom.get('usertable');
        if (!table || !window.DataTable_usertable) {
            return;
        }

        var labels = {};
        table.querySelectorAll('thead th').forEach(function (th) {
            var key = (th.className.match(/yui-dt-col-(\S+)/) || [])[1];
            if (!key) {
                return;
            }
            var select = th.querySelector('select');
            labels[key] = select && select.selectedIndex >= 0
                ? select.options[select.selectedIndex].text
                : th.textContent.replace(/\s+/g, ' ').trim();
        });

        table.querySelectorAll('tbody.yui-dt-data > tr').forEach(function (tr) {
            tr.querySelectorAll('td').forEach(function (td) {
                var key = (td.className.match(/yui-dt-col-(\S+)/) || [])[1];
                if (key && labels[key]) {
                    td.setAttribute('data-label', labels[key]);
                }
            });

            var record = DataTable_usertable.getRecord(tr);
            var suspended = !!record && Number(record.getData('valid')) === 0;
            tr.classList.toggle('user-row--suspended', suspended);

            var liner = tr.querySelector('td.yui-dt-col-userid .yui-dt-liner');
            var note = liner && liner.querySelector('.user-row__status');
            if (suspended && liner && !note) {
                note = document.createElement('span');
                note.className = 'user-row__status visually-hidden';
                note.textContent = 'Suspended'; // the badge's wording; shown on phones, read out on desktop
                liner.appendChild(note);
            } else if (!suspended && note) {
                note.remove();
            }
        });
    },

    postRenderEvent: function () {
        UserManagement.decorateRows();

        var slist = YAHOO.util.Selector.query('select[id^=_dyn_field_selector_]');
        var blist = YAHOO.util.Selector.query('a[id^=_dyn_field_sort_]');
        var i;

        for (i = 0; i < slist.length; i++) {
            slist[i].disabled = false;
            UserManagement.setDropDownRefreshEvent.call(slist[i]);
        }
        for (i = 0; i < blist.length; i++) {
            UserManagement.setSortButtonRefreshEvent.call(blist[i]);
        }

        //suspend/unsuspend user
        var elList = YAHOO.util.Selector.query('a[id^=user_suspend_]');
        YAHOO.util.Event.addListener(elList, "click", CreateDialog("usertable_suspenddialog", {
                width: "500px",
                modal: true,
                close: true,
                visible: false,
                fixedcenter: true,
                constraintoviewport: true,
                draggable: true,
                hideaftersubmit: false,
                isDynamic: false,
                header: UserManagement.oLangs.get('_AREYOUSURE'),
                body: function () {
                    var oRecord = DataTable_usertable.getRecord(this);
                    return '<form method="POST" id="usertable_suspend_dialog_form" action="' + this.href + '">'
                        + '<div id="usertable_suspend_dialog_message"></div>'
                        + '<p>' + UserManagement.oLangs.get(this.href.match('action=0') ? '_SUSPEND' : '_REACTIVATE')
                        + ': ' + oRecord.getData("userid") + "?" + '</p>'
                        + '</form>';
                },
                callback: function (o) {
                    YAHOO.util.Dom.get("ui_feedback_box").innerHTML = o.message;
                    this.destroy();
                    DataTable_usertable.refresh();
                },
            })
        );

        //user's edit dialog pop-up
        elList = YAHOO.util.Selector.query("a[id^=user_mod_]");
        YAHOO.util.Event.addListener(elList, "click", function (e) {
            var oDialog = CreateDialog("usertable_moduserdialog", {
                modal: true,
                close: true,
                visible: false,
                fixedcenter: false,
                constraintoviewport: false,
                draggable: true,
                hideaftersubmit: false,
                isDynamic: true,
                ajaxUrl: this.href,
                renderEvent: function () {
                    var form = D.get("usertable_mod_dialog")?.querySelector("form");
                    if (form) form.setAttribute("autocomplete", "off");
                    var inputs = document.querySelectorAll("#usertable_mod_dialog input");
                    inputs.forEach(function (input) {
                        input.setAttribute("autocomplete", input.type === "password" ? "new-password" : "off");
                    });
                },
                beforeSubmitEvent: function () {
                    var D = YAHOO.util.Dom;
                    var valid = true;

                    // Clear previous validation states
                    var allInputs = document.querySelectorAll("#usertable_mod_dialog input");
                    allInputs.forEach(function (input) {
                        input.style.border = "";
                        var oldAlert = input.closest("div")?.querySelector(".alert-danger");
                        if (oldAlert) oldAlert.remove();
                    });

                    var requiredFields = ["firstname", "lastname", "email"];
                    var passwordField = D.get("new_password");
                    var confirmField = D.get("new_password_confirm");

                    if (passwordField && confirmField && (passwordField.value || confirmField.value)) {
                        requiredFields.push(passwordField.id, confirmField.id);
                    }

                    requiredFields.forEach(function (id) {
                        var el = D.get(id);
                        if (el && el.value.trim() === "") {
                            var msg = (id === passwordField?.id) ? "Please type in a new password." : (id === confirmField?.id) ? "Please confirm your new password." : "Please fill all required fields.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            el.style.border = "1px solid red";
                            valid = false;
                        }
                    });

                    // First Name validation
                    var firstnameField = D.get("firstname");
                    if (firstnameField && firstnameField.value.trim() !== "") {
                        var firstname = firstnameField.value.trim();
                        var namePattern = /^[a-zA-ZÀ-ž\s'-]+$/; // allows accented letters, spaces, apostrophes, and hyphens
                        if (!namePattern.test(firstname)) {
                            var msg = "First name is invalid. Only letters, spaces, apostrophes, and hyphens are allowed.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            firstnameField.style.border = "1px solid red";
                            valid = false;
                        } else if (firstname.length < 3) {
                            var msg = "First name must be at least 3 characters long.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            firstnameField.style.border = "1px solid red";
                            valid = false;
                        } else if (firstname.length > 30) {
                            var msg = "First name must be no more than 30 characters long.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            firstnameField.style.border = "1px solid red";
                            valid = false;
                        }
                    }

                    // Last Name validation
                    var lastnameField = D.get("lastname");
                    if (lastnameField && lastnameField.value.trim() !== "") {
                        var lastname = lastnameField.value.trim();
                        var namePattern = /^[a-zA-ZÀ-ž\s'-]+$/;
                        if (!namePattern.test(lastname)) {
                            var msg = "Last name is invalid. Only letters, spaces, apostrophes, and hyphens are allowed.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            lastnameField.style.border = "1px solid red";
                            valid = false;
                        } else if (lastname.length < 3) {
                            var msg = "Last name must be at least 3 characters long.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            lastnameField.style.border = "1px solid red";
                            valid = false;
                        } else if (lastname.length > 30) {
                            var msg = "Last name must be no more than 30 characters long.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            lastnameField.style.border = "1px solid red";
                            valid = false;
                        }
                    }

                    var emailField = D.get("email");
                    if (emailField) {
                        var email = emailField.value.trim();
                        var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                        if (email !== "" && !emailPattern.test(email)) {
                            var msg = "Please enter a valid email address.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            emailField.style.border = "1px solid red";
                            valid = false;
                        }
                    }

                    if (passwordField && confirmField && passwordField.value && confirmField.value) {
                        if (passwordField.value !== confirmField.value) {
                            var msg = "Passwords do not match.";
                            LMSNotification.error(msg);
                            UserManagement.showAlert(msg);
                            passwordField.style.border = "1px solid red";
                            confirmField.style.border = "1px solid red";
                            valid = false;
                        }
                    }

                    if (!valid) {
                        YAHOO.dialog_unset["usertable_moduserdialog"].call(getDialog("usertable_moduserdialog"));
                        throw new Error("Form Validation Failed");
                    }

                    return valid;
                },
                callback: function () {
                    this.destroy();
                    DataTable_usertable.refresh();
                },
            });
            oDialog.call(this, e);
        });

        //assoc/unassoc user to/from org. branch events
        elList = YAHOO.util.Selector.query('a[id^=user_unassoc_]');
        YAHOO.util.Event.addListener(elList, "click", CreateDialog("usertable_unassocdialog", {
            width: "500px",
            modal: true,
            close: true,
            visible: false,
            fixedcenter: true,
            constraintoviewport: true,
            draggable: true,
            hideaftersubmit: false,
            isDynamic: false,
            header: UserManagement.oLangs.get('_AREYOUSURE'),
            body: function () {
                var idOrg = UserManagement.selectedOrgBranch;
                var node = TreeView_usertree._getNodeById(idOrg);
                var oRecord = DataTable_usertable.getRecord(this);
                return '<form method="POST" id="usertable_unassoc_dialog_form" action="' + this.href + '">'
                    + '<p>' + UserManagement.oLangs.get('_REMOVE_FROM_NODE') + ': ' + oRecord.getData("userid") + '?</p>'
                    + '<p>' + UserManagement.oLangs.get('_DIRECTORY_MEMBERTYPETREE') + ': ' + (node ? node.getLabel() : '') + '</p>'
                    + '</form>';
            },
            callback: function () {
                this.destroy();
                DataTable_usertable.refresh();
            }
        }));

        //user's profile pop-up
        elList = YAHOO.util.Selector.query('a[id^=user_profile_]');
        YAHOO.util.Event.addListener(elList, "click", function (e) {
            var oDialog = CreateDialog("usertable_profiledialog", {
                width: "900px",
                modal: true,
                close: true,
                visible: false,
                fixedcenter: false,
                constraintoviewport: false,
                draggable: true,
                hideaftersubmit: false,
                isDynamic: true,
                ajaxUrl: this.href,
                confirmOnly: true,
                renderEvent: function () {
                    var tabView = new YAHOO.widget.TabView("profile_dialog_tabview");
                },
                destroyEvent: function () {
                },
                callback: function () {
                    this.destroy();
                    DataTable_usertable.refresh();
                }
            });
            oDialog.call(this, e);
        });

    },

    setNumUserSelected: function (num) {
        var prefix = "num_users_selected_", D = YAHOO.util.Dom;
        D.get(prefix + "top").innerHTML = num;
        D.get(prefix + "bottom").innerHTML = num;
    },

    initEvent: function () {
        var updateSelected = function () {
            UserManagement.setNumUserSelected(this.num_selected);
        };
        var ds = DataTableSelector_usertable;
        ds.subscribe("add", updateSelected);
        ds.subscribe("remove", updateSelected);
        ds.subscribe("reset", updateSelected);
    },

    addFolderCallback: function (o) {
        if (o.node) {
            var parent = TreeView_usertree._getNodeById(o.id_parent);
            TreeView_usertree.appendNode(parent, o.node, false);
        }
        this.destroy();
    },

    toggleFolderCodes: function (show) {
        var i, codes = YAHOO.util.Selector.query('span[id^=orgchart_code_]');
        for (i = 0; i < codes.length; i++) {
            codes[i].style.display = show ? 'inline' : 'none';
        }
    }
};
