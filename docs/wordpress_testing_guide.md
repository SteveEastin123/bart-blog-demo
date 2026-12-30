# Ehrman Search Testing Guide

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 29, 2026

Run these six tests in the **private sandbox** after installation. Use sample posts and accounts with the same permissions the team uses on the blog. For screen instructions, see the **Publisher Guide**.

**Before testing:** Confirm that OpenAI is configured and working, the scheduler is running, and the blog's theme, editor extensions and membership rules are active.

| Test to perform | Expected result |
| --- | --- |
| **1. Create and edit a post** <br> Add a title and formatted text. Save the draft, reopen it, make a correction and preview it. | The title, author, formatting and correction are preserved. The draft remains unpublished. |
| **2. Featured Image** <br> Upload an image or choose one from the Media Library. Set it as the featured image, save and preview the draft. | The selected image appears in the Featured Image pane and displays where the blog's theme places it. |
| **3. Proofreading Status** <br> Have the proofreader mark the draft **Complete** and save it. Ask the narrator to find it under **Posts > All Posts** and open it. | The narrator can see **Complete** in the list and read the draft. If either is unavailable, report it without changing roles. Only users who can edit the post can see its status. |
| **4. Video and transcript** <br> With the default settings, try publishing a video without text. Then add a private transcript and publish. View the article as a reader. | Publication is blocked until you add the transcript. The video plays and the transcript stays private. |
| **5. Audience and scheduling** <br> Publish an **All Users** article with **Automatic** metadata and no cutoff. Use a clear subject and discuss a named person or text. Select **View Metadata** in the publication notice. <br> Publish a **Gold** post and schedule a **Platinum** post, both without cutoffs. Open all three posts as a visitor, a Gold member and a Platinum member. | Once processing finishes, the All Users post shows **Approved**. **Topics** reflect the main subject and **Keywords** identify relevant details, such as the person or text. <br> Everyone can read the All Users post. Only Gold and Platinum members can read the full Gold post. The Platinum post goes live at the scheduled time, and only Platinum members can read it in full. |
| **6. Public Preview Cutoff** <br> On an **All Users** draft, insert a cutoff, move it, remove it and insert it again. Publish and compare the article signed out and as an authorized member. | The cutoff moves or disappears as requested without changing the text. The visitor sees only the preview. The member sees the full article. Neither sees raw shortcodes. |
