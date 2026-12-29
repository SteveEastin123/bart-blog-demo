# Ehrman Search Testing Guide

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 29, 2026

## 1. Test environment

**Use a private sandbox and sample posts.** Confirm the site's theme, editor extensions and membership rules are active. For screen instructions, see the **Publisher Guide**.

Publish test posts only with approved AI charges, a configured key and a working scheduler. Otherwise, keep automatic processing paused and skip publishing, metadata generation and Ask AI.

## 2. Adding a post

### 2.1 Drafts and media

| Area | What to verify |
| --- | --- |
| Add Post | One editor and one set of publishing controls appear. A new post starts with **All Users**, **In Progress** and the site's default metadata mode. |
| Save and reopen | Title, author, formatting and links survive a draft save and preview. The draft stays private. The proofreading handoff is covered in [section 3.2](#32-the-editorial-handoff). |
| Images and video | Test uploads, Media Library items and video links. Replacing or removing the optional featured image leaves images in the article intact. |

### 2.2 Publishing and metadata

- **Manual:** Publishing does not generate metadata. Request a proposal and edit its topics and keywords. Approval saves the changes and starts vector creation.
- **Automatic:** A new article publishes without a review step. In **Blog Search > Post Metadata**, metadata and vector processing finish once. A per-post choice does not change the site default.
- **Scheduling:** Neither mode publishes early. When the post goes live, Automatic starts processing and Manual waits for the publisher.
- **Revision:** Regenerating keeps the previous metadata active until approval. Search shows no duplicate.

### 2.3 Videos and transcripts

- **With written content:** A summary in the post or a private transcript is enough for Automatic. When both are present, metadata reflects both. The video plays and the private transcript is not displayed.
- **Video alone:** Automatic requires text before publishing or scheduling. Manual allows publication but shows **Needs text**. Adding a transcript lets the publisher generate and approve metadata without republishing.

<!-- page -->

## 3. WordPress roles and permissions

### 3.1 What each role can do

Use separate accounts, including two Authors, to compare the same post as its owner and as another user. These expectations assume standard WordPress roles. If the blog uses custom permissions, compare the results with the access the site owner intends.

| Staff role | Expected access |
| --- | --- |
| Administrator | Can use the publishing controls and manage posts and metadata for any author. Use this account as a comparison, not as the only tester. |
| Editor | Can proofread, edit, publish and schedule another author's post and manage its metadata without taking ownership. |
| Author | Can publish, schedule and manage metadata for their own posts. Cannot edit another author's post, change its proofreading status or manage its metadata. |
| Contributor | Can write and save their own draft in the standard editor but cannot publish it or generate search metadata. |
| Subscriber | Cannot add or edit posts, see staff proofreading indicators or manage search metadata. |

### 3.2 The editorial handoff

Use one draft throughout the handoff. Close the editor before the next person opens it.

- **Author to Editor:** An Author saves a draft. The Editor corrects the text, marks **Proofreading Status** as **Complete** and saves. The post remains unpublished and the original author is unchanged.
- **Back to the Author:** The Author sees the correction and saved status after reopening. Check that **Posts > All Posts** agrees with the editor. The second Author cannot change the draft or its status.
- **Audio team:** With the account normally used for recording, check whether the narrator can find the draft, see **Complete** and read the article. The status is visible only to users who can edit that post. Report a mismatch with the team's workflow rather than granting broader access for the test.

### 3.3 After publication

Compare a Manual post published by its Author with an Automatic post scheduled by an Editor for that Author. Both retain the right byline. In **Post Metadata**, the owner and Editor can manage both posts, but the second Author cannot. Confirm the scheduled post generates metadata when it goes live.

**On a sandbox with linked articles**, open an imported article's metadata as an authorized editor. Confirm the title and WordPress ID match. Opening the editor and canceling leaves the approved metadata unchanged. If the articles were not linked, this check does not apply.

<!-- page -->

## 4. Membership and public previews

Open the published article in separate browser sessions for each reader below. Do not use the editor preview.

**If a reader sees protected content in error, stop, take the post offline and notify the administrator.**

### 4.1 Audience without a cutoff

| Audience | Signed-out visitor | Gold member | Platinum member |
| --- | --- | --- | --- |
| All Users | Full article | Full article | Full article |
| Gold | Restricted | Full article | Full article |
| Platinum | Restricted | Restricted | Full article |

**Restricted** means the reader cannot read the full article. Without the site's membership rules, access remains unverified even if the saved tags are correct.

Changing **Audience** replaces the previous membership tag. **All Users** removes both Gold and Platinum tags. Other tags and any existing preview cutoff remain intact.

### 4.2 Public Preview Cutoff

- **Placement:** Compare an exact word limit with **Finish the paragraph**. The latter includes the rest of the paragraph containing the last preview word. A word count alone does not insert a cutoff.
- **Changes:** Move, remove and reinsert the cutoff. The post keeps its text and formatting, with no duplicate codes. An invalid cutoff leaves the content intact.
- **Reader view:** Compare both sides of the cutoff. Authorized readers see the full article. Other readers cannot see the protected text or video. No reader sees raw shortcodes.
- **Combined protection:** On a scheduled Platinum post with a cutoff, the membership tag and cutoff both survive publication. A visitor and a Gold member cannot see the protected portion.

## 5. Search verification

Check all three menu links on desktop and mobile. Use a new article with approved metadata if available.

- **Browse Topics:** Find the article under an assigned topic and open it.
- **Keyword Search:** Use a suggested keyword from the article and confirm the result opens the right post.
- **Ask AI:** With approval, ask a familiar question. Expect relevant articles, not a specific ranking.

**After testing:** Cancel scheduled test posts, remove test content and report problems or gaps.
