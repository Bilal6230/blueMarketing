<div class="modal fade bm-task-editor" id="bm-task-collaboration" tabindex="-1" role="dialog" aria-labelledby="bm-task-collaboration-title" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 id="bm-task-collaboration-title" class="modal-title">Task collaboration</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <div class="modal-body">
   <div data-collaboration-loading role="status">Loading task…</div>
   <div data-collaboration-body hidden>
    <div class="d-flex justify-content-between align-items-center mb-3"><h5 data-collaboration-task></h5><button class="btn btn-outline-secondary btn-sm" type="button" data-collaboration-refresh>Refresh</button></div>
    <section class="border rounded p-3 mb-3">
     <h6>Checklist <small data-checklist-count class="text-muted"></small></h6>
     <div data-checklist-items></div>
     <form data-task-collaboration-action="add" data-ajax="off" class="mt-2" novalidate hidden>@csrf
      <div class="form-group mb-2"><label for="task-checklist-new">New step</label><input class="form-control" id="task-checklist-new" name="title" maxlength="255" required></div>
      <button class="btn btn-primary btn-sm" type="submit">Add step</button>
     </form>
    </section>
    <section class="border rounded p-3 mb-3">
     <h6>Deadline reminders</h6>
     <p class="text-muted small">Reminders go to the assigned employee and authorized manager before the end of the due date. Managers also receive an overdue alert.</p>
     <div data-task-reminder-summary></div>
     <form data-task-collaboration-action="reminders" data-ajax="off" class="mt-2" novalidate hidden>@csrf
      <div class="form-check"><input type="checkbox" id="task-reminder-day" class="form-check-input" name="minutes[]" value="1440"><label for="task-reminder-day" class="form-check-label">One day before</label></div>
      <div class="form-check"><input type="checkbox" id="task-reminder-hour" class="form-check-input" name="minutes[]" value="60"><label for="task-reminder-hour" class="form-check-label">One hour before</label></div>
      <button type="submit" class="btn btn-primary btn-sm mt-2">Save reminders</button>
     </form>
    </section>
    <section class="border rounded p-3 mb-3">
     <h6>Conversation</h6><div class="mb-2" data-task-comments style="max-height:260px;overflow:auto"></div>
     <form data-task-collaboration-action="comment" data-ajax="off" novalidate hidden>@csrf
      <div class="form-group"><label for="task-comment">Comment</label><textarea id="task-comment" name="text" class="form-control" rows="3" required maxlength="2000"></textarea></div>
      <button class="btn btn-primary btn-sm" type="submit">Post comment</button>
     </form>
    </section>
    <section class="border rounded p-3 mb-3"><h6>Completion evidence files</h6><div data-task-evidence></div><p class="text-muted small mb-0">Upload a photo or PDF through Update status → Completed.</p></section>
    <section class="border rounded p-3"><h6>Checklist and reminder history</h6><div data-task-collaboration-history style="max-height:220px;overflow:auto"></div></section>
   </div>
  </div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
