function checkAll(master) {
    document.querySelectorAll(".deleteselected").forEach(cb => cb.checked = master.checked);
    updateButtonVisibility();};

function updateSelectAll() {
    const allQuest = document.querySelectorAll(".deleteselected");
    const allChecked = [...allQuest].every(cb => cb.checked);
    document.getElementById("deleteselectedall").checked = allChecked;
    updateButtonVisibility();
};

function updateButtonVisibility() {
    const allQuest = document.querySelectorAll(".deleteselected");
    const anyChecked = [...allQuest].some(cb => cb.checked);
    document.getElementById("delete-selected-quest").style.display = anyChecked ? "inline-block" : "none";
};
function deleteSubmit(){
    const checkquest = document.querySelectorAll(".deleteselected");
    const idTest = document.getElementById("delete-selected-quest").dataset.idtest;
    const uriBack = document.getElementById("delete-selected-quest").dataset.uriback;
    let con = confirm('Are you sure you want to delete all selected questions?');
    if(con == false){return;}
    var checkedQuestValues = "";
    checkquest.forEach(cb => {
        if (cb.checked) {
            checkedQuestValues += cb.value + ",";
        };
    });
    window.location ="index.php?modname=test&op=deleteselectedquest&idTest=" + idTest + uriBack + "&idQuest=" + checkedQuestValues;
}