# Ehrman Search Testing Guide

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 30, 2026

Run these six tests in a **private sandbox** with the blog's theme and editor extensions. Use non-sensitive sample posts and separate accounts matching staff roles. For screen instructions, see the **Publisher Guide**.

**Before testing:** Confirm OpenAI works. Ask the installer to run `wp cron test` and confirm success, or check that the host's external scheduler runs WordPress jobs.

**Reader access:** Check membership rules and shortcodes (Installation and Integration Guide, section 5.3). If setup or a member account is missing, mark the affected checks in 5b and 6 **blocked**.

| Test to perform | Expected result |
| --- | --- |
| **1. Create and edit a post** <br> Add a title and formatted text. Save the draft, reopen it, make a correction, save again and preview it. | The title, author, formatting and correction are preserved. The draft remains unpublished. |
| **2. Featured Image** <br> Upload an image or choose one from the Media Library. Set it as the featured image, save and preview the draft. Leave the editor before handing it off. | The image appears in the **Featured image** pane and where the theme places it in the preview. |
| **3. Proofreading Status** <br> Proofreader: select **Complete**, save and leave the editor. Narrator: go to **Posts > All Posts** and choose **Preview**. Do not take over a locked draft. | The narrator sees **Complete** in the list and can read the draft. Only users who can edit the post see its status. Report missing access without changing roles. |
| **4. Video and transcript** <br> With **Automatic** metadata, try publishing a video with no article text or transcript. Then add a private transcript, publish and watch the video signed out. | The first attempt is blocked. With no article text, **Automatic** requires a transcript even though the field says optional. The video plays and the transcript is not displayed. |
| **5a. Automatic metadata** <br> Publish an **All Users** article about a named person or text with **Automatic** metadata and no cutoff. Select **View Metadata** in the publication notice. | If the status is **Generating**, wait and select **Refresh status**. Expect **Status: Complete** and **Semantic vector: Complete**. Topics match the subject and keywords identify relevant details. |
| **5b. Audience and scheduling** <br> Publish a **Gold** post and schedule a **Platinum** post several minutes ahead in the site's time zone. Use no cutoffs. Check the scheduled post before it goes live. Then open all three posts, including 5a, as each reader. | The Platinum post is hidden until it goes live at the scheduled time. Full articles available to each reader: <br> **Signed out:** All Users only. <br> **Gold member:** All Users and Gold. <br> **Platinum member:** All three. |
| **6. Public Preview Cutoff** <br> On a long **All Users** draft, select **Insert Cutoff**. Change the word count to reach another paragraph. Select **Update Cutoff**, **Remove Cutoff**, then **Insert Cutoff** again. Publish and compare reader views. | With **Finish the paragraph** checked, the cutoff moves to the new paragraph's end. Removing it leaves the text intact. Signed out, you see only the preview. An authorized member sees the full post. Neither sees raw shortcodes. |
